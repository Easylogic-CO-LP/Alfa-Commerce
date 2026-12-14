<?php

/**
 * A STYLE SETTING SAYS IN PLAIN WORDS WHAT IT DOES; THE CSS VARIABLE IT STANDS FOR SHOWS APART, ON A LINE OF ITS OWN.
 *
 * The owner's ruling of 4 Dec: the help of a colour or style setting is written for a plain user, and the CSS variable
 * behind it stays there for a developer. The description says what the setting does and what an empty value gives;
 * under it, on a line of its own in small type, "CSS: --name", the name as code. The name lives in the field's XML
 * (cssvariables="--name"), never in a language string, so no translation can touch it. The owner's ruling of 9 Dec:
 * the component knows no module, a module may use the component's shared pieces, and nothing is copied without need.
 * So the fields stay Joomla's own types, and Joomla's own layoutIncludePath picks their row: the component's one row
 * layout (cssline/joomla/form/renderfield.php, Joomla's row with the line added by form.cssvariables) for the Alfa
 * modules, whose catalogue card look editor draws the same line layout; Easy Articles, an extension of its own that
 * needs nothing of Alfa Commerce, has the same two small layouts in its own folder. A shop worker's form shows no CSS
 * at all (the owner's ruling for labels): a label's and a discount badge's colours say in plain words what an empty
 * value gives, and Joomla draws them as its own colour field.
 *
 *   [SV1] ★ no language string of the package names a CSS variable: every en-GB file it ships (the component's, the
 *         five modules', the plugins'), no "--name" in any string.
 *   [SV2] ★ each style setting names its variables in its XML, the ones in this suite's table, as Joomla's own colour
 *         or number type whose row comes from the line's folder: the component's for the Alfa modules, the module's own
 *         for Easy Articles; no other field of those forms is one.
 *   [SV3] ★ each setting's row in its admin form is Joomla's own row, the description in plain words, then the
 *         variables on a line of their own: <small class="form-text">CSS: <code>--name</code></small>, with the
 *         description's classes, after it; a name that is no CSS variable's is not shown, a field that names none
 *         draws as Joomla draws it, and the line's words are code.
 *   [SV4] ★ each setting's variable is the one its CSS reads: the module's stylesheet, or the rule its dispatcher
 *         writes, reads var(--name), and the dispatcher writes that variable from that setting (a dark twin through
 *         the same list).
 *   [SV5] ★ every setting of a Style tab that its dispatcher writes to a variable the CSS reads shows the line, so a
 *         new one cannot miss it; no setting of a Style tab is written to a variable nothing reads.
 *   [SV6] the card look editors of the catalogue and the articles draw their settings' variables through the same
 *         line, after the description and not inside it; their old "CSS variables:" words are gone.
 *   [SV7] ★ the component's own forms show no CSS line anywhere: none of its forms names a CSS variable or asks for
 *         the line's row, its label and discount badge colours draw as Joomla's own colour field, and none of its
 *         screens or layouts draws the line.
 *   [SV8] ★ the component knows no module and Easy Articles needs nothing of Alfa Commerce for its line: the
 *         component's line layouts name no module; Easy Articles' manifest and layouts name no Alfa Commerce class,
 *         layout or folder, its rows and its card look editor draw its own layouts, and they draw the same markup as
 *         the component's.
 *   [SV9] ★ each style setting's chain, followed to its end: the variable reaches, through
 *         the stylesheet's own variables, a rule that paints with it, and that rule asks only for classes the module
 *         draws; where the stylesheet sets the same variable on the module's root it weighs no more than the rule the
 *         dispatcher writes (light and dark), and nothing sets it below the root; no rule asks for a class only the
 *         root carries below the root (the cart's opening effects); each choice a module prints as a class has its
 *         rules (the cart's and the filters panel's opening effects, the floating button's positions), the loading
 *         animation's keyframes are there and the group icons drawn; the horizontal offset shows only for the
 *         positions whose rule reads it; the card look editors' selectors ask only for classes the cards draw; and a
 *         dark twin says the colour above applies to light mode only where the stylesheet has a dark value for its
 *         variable (the palette), else that it applies to dark mode too (a part).
 *   [SV10] ★ an update empties the filters' colours that still hold their old fixed defaults (the blues, the white, the
 *         disabled grey and the slider's black, in any case and with spaces around), which now stay empty and take the
 *         store's colour for their role; a colour of the shop's own, the dark twins, other settings and other modules
 *         are left alone, and the manifest stores none of those defaults any more.
 *   [SV11] ★ the filters' Secondary text colours its places, and its help names none of them: each place takes its
 *         text colour from the setting (the reset links, the arrow buttons that apply a price or a discount, the
 *         results button while it cannot be pressed, the message of a group's search that finds nothing, the count of
 *         further colours that the colour field type's chip draws, and the subcategories button while its own colour
 *         is empty), every rule that takes it is one of them, and a list's Show more link keeps the text's colour. The
 *         help says what the colour is for in general words: no place in the words of this list, no word of where or
 *         when a text shows, no Show more link (the owner's rule: a help gives no place of the display, which the
 *         layout or the template may change).
 *   [SV12] ★ one dark rule in two kinds, read from the cascade for every colour setting with a dark twin, chosen for
 *         light only, for dark only, for both and for neither, on a light page, a page declared dark and an auto page
 *         on a dark device: the palette's (Background, Text, Secondary text, Lines, Accent) light colour stays on the
 *         light page and the dark page takes the theme's; a part's light colour serves both modes; a dark colour wins
 *         in dark and never reaches light; left empty, each is the theme's in both modes, the cart's counter too (the
 *         owner, 9 Dec: the counter is a part). Each module's Style note gives the reason of each kind.
 *   [SV13] ★ a page that declares no theme keeps every module light, as the storefront palette and the template: no
 *         stylesheet or dispatcher of the five modules keys a dark rule on anything but the palette's two selectors.
 *   [SV14] ★ no colour setting of the five modules stores a colour by default and no dispatcher asks for one with a
 *         colour of its own; each filters part left empty takes its role's colour in every rule that reads it, and on
 *         a filled part the text and the tick pair with the fill.
 *   [SV15] ★ the catalogue card's border is drawn by the module's own templates in its Lines and borders, with no
 *         colour of its own; the variable nothing wrote, and its black fallback, are gone from every shipped file.
 *   [SV16] ★ the cart: a line's chosen options have one stylesheet, loaded by the cart.field layout and by the module,
 *         and no copy; in the cart their label and value and the shipping words take the cart's Text and Secondary
 *         text; the stepper takes the cart's Lines and Corner radius; one Corner radius rounds the panel in every
 *         opening, the checkout button, the close button at three quarters and the stepper, the counter staying a
 *         pill; a class a module's script puts on the page's root has a rule for that element (the scroll lock).
 *   [SV17] ★ the storefront palette, the stepper, the cart page's look and the shared look of a line's options name no
 *         module.
 *
 * Joomla's administrator application, with no database: the forms load from this copy's files and each field is
 * drawn as the module's and the component's edit screens draw it.
 *
 *   php tests/admin/style-variables-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/style-variables-suite.php
 *
 * In repository mode the docroot's administrator/components/com_alfa must be this copy (a link to its administrator
 * folder), and its modules/mod_easy_articles too (a link to this copy's module), since Joomla reads the rows' layouts
 * from there.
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
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$formsDir = $installed ? $component . '/forms' : $component . '/administrator/forms';
$adminLayouts = $installed ? $component . '/layouts' : $component . '/administrator/layouts';
$siteLayouts = $installed ? $docroot . '/components/com_alfa/layouts' : $component . '/site/layouts';
$adminTmpl = $installed ? $component . '/tmpl' : $component . '/administrator/tmpl';
$siteTmpl = $installed ? $docroot . '/components/com_alfa/tmpl' : $component . '/site/tmpl';
$siteForms = $installed ? $docroot . '/components/com_alfa/forms' : $component . '/site/forms';
$shopMedia = $installed ? $docroot . '/media/com_alfa' : $component . '/media';
// Joomla installs a plugin under the site's plugins folder, by its group and element, as the repository holds it.
$pluginsDir = ($installed ? $docroot : $component) . '/plugins';
$configFile = $installed ? $component . '/config.xml' : $component . '/administrator/config.xml';
$adminLanguage = $installed ? null : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($adminSrc . '/Helper/AlfaHelper.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (realpath($docroot . '/administrator/components/com_alfa/layouts') !== realpath($adminLayouts)) {
    fwrite(STDERR, "The docroot's administrator/components/com_alfa is not this copy: Joomla would draw its layouts, not these. Link it to this copy's administrator folder, or run the installed copy.\n");
    exit(2);
}

if (!$installed && realpath($docroot . '/modules/mod_easy_articles/layouts') !== realpath($component . '/modules/mod_easy_articles/layouts')) {
    fwrite(STDERR, "The docroot's modules/mod_easy_articles is not this copy: Joomla would draw its rows from there. Link it to this copy's module, or run the installed copy.\n");
    exit(2);
}

/** The folder each module's style rows come from, as its fields name it: the component's, or the module's own. */
const ROW_FOLDERS = [
    'mod_alfa_catalog' => 'administrator/components/com_alfa/layouts/cssline',
    'mod_alfa_cart' => 'administrator/components/com_alfa/layouts/cssline',
    'mod_alfa_filters' => 'administrator/components/com_alfa/layouts/cssline',
    'mod_alfa_search' => 'administrator/components/com_alfa/layouts/cssline',
    'mod_easy_articles' => 'modules/mod_easy_articles/layouts/cssline',
];

/** A file of one of the five modules: its own folder in the repository, the site's folders once installed. */
$moduleFile = static function (string $module, string $relative) use ($installed, $component, $docroot): string {
    if (!$installed) {
        return $component . '/modules/' . $module . '/' . $relative;
    }

    if (str_starts_with($relative, 'media/')) {
        return $docroot . '/media/' . $module . substr($relative, 5);
    }

    if (str_starts_with($relative, 'language/')) {
        return $docroot . '/' . $relative;
    }

    return $docroot . '/modules/' . $module . '/' . $relative;
};

/**
 * A setting and its dark twin, which sets the same variable when the page is dark.
 *
 * @param array<string, list<string>> $fields The light settings and their variables.
 *
 * @return array<string, list<string>> With each one's twin.
 */
function with_dark(array $fields): array
{
    $all = [];

    foreach ($fields as $name => $variables) {
        $all[$name] = $variables;
        $all[$name . '_dark'] = $variables;
    }

    return $all;
}

/**
 * The style settings and the CSS variables each stands for: the five modules' Style tabs (their dispatchers' lists).
 */
$styleForms = [
    'mod_alfa_catalog' => ['module' => 'mod_alfa_catalog', 'fieldset' => 'style', 'fields' => with_dark([
        'style_surface' => ['--mod-alfa-catalog-surface'],
        'style_text' => ['--mod-alfa-catalog-surface-color'],
        'style_muted' => ['--mod-alfa-catalog-muted'],
        'style_hairline' => ['--mod-alfa-catalog-hairline'],
        'style_accent' => ['--mod-alfa-catalog-accent'],
    ])],
    'mod_easy_articles' => ['module' => 'mod_easy_articles', 'fieldset' => 'style', 'fields' => with_dark([
        'style_surface' => ['--easy-articles-surface'],
        'style_text' => ['--easy-articles-surface-color'],
        'style_muted' => ['--easy-articles-muted'],
        'style_hairline' => ['--easy-articles-hairline'],
        'style_accent' => ['--mod-easy-articles-accent'],
    ])],
    'mod_alfa_cart' => ['module' => 'mod_alfa_cart', 'fieldset' => 'style', 'fields' => with_dark([
        'style_surface' => ['--alfa-cart-surface'],
        'style_text' => ['--alfa-cart-surface-color'],
        'style_muted' => ['--alfa-cart-muted'],
        'style_hairline' => ['--alfa-cart-hairline'],
        'togglerColor' => ['--mod-alfa-cart-toggler-color'],
        'togglerCounterColor' => ['--mod-alfa-cart-counter-color'],
        'checkoutColor' => ['--mod-alfa-cart-checkout-color'],
        'checkoutTextColor' => ['--mod-alfa-cart-checkout-text-color'],
    ]) + ['style_radius' => ['--alfa-cart-radius', '--alfa-cart-radius-panel']]],
    'mod_alfa_search' => ['module' => 'mod_alfa_search', 'fieldset' => 'style', 'fields' => with_dark([
        'style_surface' => ['--alfa-search-surface'],
        'style_text' => ['--alfa-search-surface-color'],
        'style_muted' => ['--alfa-search-muted'],
        'style_hairline' => ['--alfa-search-hairline'],
    ]) + ['style_radius' => ['--alfa-search-radius']]],
    'mod_alfa_filters' => ['module' => 'mod_alfa_filters', 'fieldset' => 'styling', 'fields' => with_dark([
        'style_surface' => ['--alfa-filters-surface'],
        'style_muted' => ['--alfa-filters-text-secondary', '--alfa-filters-text-muted'],
        'style_hairline' => ['--alfa-filters-border'],
        'checkbox_color' => ['--mod-alfa-filters-checkbox-color'],
        'checkbox_color_before' => ['--mod-alfa-filters-checkbox-color-before'],
        'checkbox_color_disabled' => ['--mod-alfa-filters-checkbox-color-disabled'],
        'submit_color' => ['--mod-alfa-filters-submit-color'],
        'submit_color_hover' => ['--mod-alfa-filters-submit-color-hover'],
        'submit_color_text' => ['--mod-alfa-filters-submit-color-text'],
        'filter_btn_color' => ['--mod-alfa-filters-toggler-color'],
        'subcategory_toggle_color' => ['--mod-alfa-filters-subcategory-toggle-color'],
        'subcategory_hover_toggle_color' => ['--alfa-filters-toggle-color-hover'],
        'filter_text_color' => ['--alfa-filters-text'],
        'filter_text_color_hover' => ['--mod-alfa-filters-filter-text-color-hover'],
        'slider_color' => ['--alfa-filters-track-active-color'],
    ]) + [
        'style_radius' => ['--alfa-filters-radius-base'],
        'panel_padding' => ['--alfa-filters-panel-padding', '--alfa-filters-panel-padding-inline'],
        'column_margin' => ['--alfa-filters-column-margin'],
        'column_padding' => ['--alfa-filters-column-padding'],
    ]],
];

/**
 * The colour fields of the component's own forms: a shop worker's, drawn as Joomla's colour field, no CSS at all. A
 * label's colours are written once, in label_look.xml; a shop's label and a product's own label carry them from there
 * (LabelLook), so those two forms are read as their models build them.
 */
const COMPONENT_COLOURS = ['label.xml' => ['bg', 'color'], 'label_look.xml' => ['bg', 'color'], 'item_own_label.xml' => ['bg', 'color'], 'discount.xml' => ['tag_bg', 'tag_color']];

/** The forms that carry a label's look from label_look.xml. */
const LOOK_FORMS = ['label.xml', 'item_own_label.xml'];

/** The class of each module's outer element, the one its dispatcher's rules are written for (with the instance's). */
const ROOTS = [
    'mod_alfa_catalog' => 'mod-alfa-catalog',
    'mod_easy_articles' => 'mod-easy-articles',
    'mod_alfa_cart' => 'mod-alfa-cart',
    'mod_alfa_search' => 'alfasearch-wrapper',
    'mod_alfa_filters' => 'mod-alfa-filters-wrapper',
];

/**
 * The classes only a module's outer element carries: its own, then the choices its template prints there (a setting
 * whose options are the classes). A rule asks for them joined to the root, never on an element inside it.
 */
const ROOT_ONLY = [
    'mod_alfa_cart' => ['classes' => ['mod-alfa-cart'], 'choices' => ['animation']],
    'mod_alfa_filters' => ['classes' => ['mod-alfa-filters-wrapper', 'filters-fixed'], 'choices' => ['fixed_pos']],
];

/** A CSS variable's name as a language string would carry it. */
const VARIABLE_IN_TEXT = '/(?<![\w-])--[a-z][a-z0-9-]*/';

// The site's configuration as this run names it: a database no one listens on, so nothing reaches one.
final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'style_variables_suite';
    public $password = '';
    public $db = 'style_variables_suite';
    public $dbprefix = 'x_';
    public $secret = 'style-variables-suite';
    public $live_site = '';
    public $debug = false;
    public $session_handler = 'none';
    public $lifetime = 15;
    public $offset = 'UTC';
    public $caching = 0;
    public $cache_handler = 'file';
    public $error_reporting = 'default';
    public $sitename = 'Shop';
}

// A web request for a module's edit screen.
$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_modules&view=module&layout=edit';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';
require_once \dirname(__DIR__) . '/harness/Components.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\LabelLook;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Layout\FileLayout;

/**
 * A site's database that holds nothing: every read answers no rows, every write is taken. The session and the
 * user a form asks for find none, and the forms draw.
 */
final class StyleVariablesSuiteDatabase extends \Joomla\Database\Mysqli\MysqliDriver
{
    public function connect()
    {
    }

    public function connected()
    {
        return true;
    }

    public function escape($text, $extra = false)
    {
        return addslashes((string) $text);
    }

    protected function prepareStatement(string $query): \Joomla\Database\StatementInterface
    {
        return new StyleVariablesSuiteStatement();
    }

    public function execute()
    {
        return true;
    }

    public function getVersion()
    {
        return '8.0.0';
    }

    public function getTableList()
    {
        return [];
    }

    public function getTableColumns($table, $typeOnly = true)
    {
        return [];
    }

    public function loadObjectList($key = '', $class = \stdClass::class)
    {
        return [];
    }

    public function loadObject($class = \stdClass::class)
    {
        return null;
    }

    public function loadAssocList($key = null, $column = null)
    {
        return [];
    }

    public function loadAssoc()
    {
        return null;
    }

    public function loadColumn($offset = 0)
    {
        return [];
    }

    public function loadResult()
    {
        return null;
    }

    public function loadRow()
    {
        return null;
    }

    public function loadRowList($index = null)
    {
        return [];
    }

    public function getAffectedRows()
    {
        return 0;
    }

    public function insertid()
    {
        return 0;
    }
}

/**
 * A statement of that database: it runs and finds no row.
 */
final class StyleVariablesSuiteStatement implements \Joomla\Database\StatementInterface
{
    public function bindParam($parameter, &$variable, string $dataType = \Joomla\Database\ParameterType::STRING, ?int $length = null, ?array $driverOptions = null)
    {
        return true;
    }

    public function closeCursor(): void
    {
    }

    public function errorCode()
    {
        return '00000';
    }

    public function errorInfo()
    {
        return ['00000', null, null];
    }

    public function execute(?array $parameters = null)
    {
        return true;
    }

    public function fetch(?int $fetchStyle = null, int $cursorOrientation = \Joomla\Database\FetchOrientation::NEXT, int $cursorOffset = 0)
    {
        return false;
    }

    public function rowCount(): int
    {
        return 0;
    }

    public function setFetchMode(int $fetchMode, ...$args): void
    {
    }
}

$container = Factory::getContainer();
// Joomla's database service is protected from being set again: the stand-in takes its place in the container's map.
$resources = new ReflectionProperty(\Joomla\DI\Container::class, 'resources');
$resources->setValue($container, [\Joomla\Database\DatabaseInterface::class => new \Joomla\DI\ContainerResource(
    $container,
    new StyleVariablesSuiteDatabase(['host' => '127.0.0.1:1', 'user' => 'none', 'password' => '', 'database' => 'none', 'prefix' => 'x_']),
    \Joomla\DI\ContainerResource::SHARE | \Joomla\DI\ContainerResource::PROTECT,
)] + $resources->getValue($container));
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$language = $app->getLanguage();
$language->load('com_alfa', JPATH_ADMINISTRATOR);

// This copy's sentences, in repository mode (the docroot's own files may be older than the copy).
$strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
$own = static function (string $file) use ($language, $strings): void {
    $read = parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];
    $strings->setValue($language, array_map(static fn (string $text): string => str_replace('\\"', '"', $text), $read) + $strings->getValue($language));
};

if ($adminLanguage !== null) {
    $own($adminLanguage);
}

foreach ($styleForms as $form) {
    $own($moduleFile($form['module'], 'language/en-GB/' . $form['module'] . '.ini'));
}

$app->loadDocument();
// The administrator's layouts ask the application for its template, which Joomla reads from the database: an installed
// one is pinned, as the suites that draw the administrator's layouts do.
// The template the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);
// com_alfa installed and on, as Joomla reads it from the database (the stand-in holds no row): Joomla draws a
// component's layouts only for one it finds enabled.
Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

/** The file a form loads from: a module's manifest, or a form of the component's by its file name. */
$formFile = static fn (array $form): string => isset($form['module'])
    ? $moduleFile($form['module'], $form['module'] . '.xml')
    : $formsDir . '/' . $form['file'];

/**
 * A field's XML element in its form, and the group Joomla files it under (its <fields> parents, by name).
 *
 * @return array{0: \SimpleXMLElement|null, 1: string|null}
 */
$element = static function (array $form, string $name) use ($formFile): array {
    $xml = simplexml_load_file($formFile($form));
    $scope = isset($form['fieldset']) ? '//fieldset[@name="' . $form['fieldset'] . '"]' : '';
    $found = $xml->xpath($scope . '//field[@name="' . $name . '"]')[0] ?? null;

    if ($found === null) {
        return [null, null];
    }

    $groups = array_map(static fn (\SimpleXMLElement $fields): string => (string) $fields['name'], $found->xpath('ancestor::fields[@name]'));

    return [$found, $groups === [] ? null : implode('.', $groups)];
};

/**
 * A form of the table as its edit screen loads it: for a module, com_modules' form with the module's <config> merged
 * in; a form that carries a label's look with it (LabelLook); Joomla's inline help on, as both screens have it (the
 * "Toggle Inline Help" button), unless asked otherwise.
 */
$loadForm = static function (array $form, bool $inlineHelp = true) use ($formFile): Form {
    static $count = 0;
    $loaded = new Form('style-variables-' . ++$count, ['control' => 'jform']);
    $loaded->load($inlineHelp ? '<form><config><inlinehelp button="show"/></config></form>' : '<form/>');

    if (\in_array($form['file'] ?? '', LOOK_FORMS, true)) {
        $loaded->load(LabelLook::form(file: $formFile($form)), false);
    } else {
        $loaded->loadFile($formFile($form), false, isset($form['module']) ? '//config' : false);
    }

    return $loaded;
};

/**
 * A field's drawn row, read: its control-group's own children, the description, the variables' line and their order.
 *
 * @return array{row: bool, description: string|null, descriptionClass: string|null, line: string|null, lineClass: string|null, codes: list<string>, lineAfterDescription: bool, lineOutsideDescription: bool}
 */
$read = static function (string $html): array {
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><div id="suite-root">' . $html . '</div>');
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);
    $controls = $xpath->query('//div[@id="suite-root"]/div[contains(concat(" ", @class, " "), " control-group ")]/div[@class="controls"]')->item(0);
    $out = ['row' => $controls !== null, 'description' => null, 'descriptionClass' => null, 'line' => null, 'lineClass' => null, 'codes' => [], 'lineAfterDescription' => false, 'lineOutsideDescription' => false];

    if ($controls === null) {
        return $out;
    }

    $description = null;
    $line = null;
    // The place of each among the controls' own blocks, in the order they are drawn.
    $descriptionAt = -1;
    $lineAt = -1;

    foreach ($xpath->query('./div', $controls) as $at => $div) {
        if (!$div instanceof DOMElement) {
            continue;
        }

        $small = $xpath->query('./small[@class="form-text"]', $div)->item(0);

        if (str_ends_with($div->getAttribute('id'), '-desc')) {
            $description = $div;
            $descriptionAt = $at;
        } elseif ($small !== null && str_starts_with(trim($small->textContent), 'CSS:')) {
            $line = $div;
            $lineAt = $at;
        }
    }

    if ($description !== null) {
        $out['description'] = trim(preg_replace('/\s+/', ' ', $description->textContent));
        $out['descriptionClass'] = $description->getAttribute('class');
    }

    if ($line !== null) {
        $out['line'] = trim(preg_replace('/\s+/', ' ', $line->textContent));
        $out['lineClass'] = $line->getAttribute('class');
        $out['codes'] = array_map(static fn (DOMNode $code): string => $code->textContent, iterator_to_array($xpath->query('./small/code', $line)));
        $out['lineOutsideDescription'] = $description === null || !str_contains($description->textContent, 'CSS:');
        $out['lineAfterDescription'] = $lineAt > $descriptionAt;
    }

    return $out;
};

// SV1
echo "SV1 no language string names a CSS variable\n";
$check('[SV1] the judge finds a variable in a sentence, and nothing in a hyphenated word or the package\'s placeholders', [
    preg_match_all(VARIABLE_IN_TEXT, 'Empty uses the --alfa-label-bg token.'),
    preg_match_all(VARIABLE_IN_TEXT, '- Select country -'),
    preg_match_all(VARIABLE_IN_TEXT, 'view-all, 2--3, <!-- a comment -->'),
], [1, 0, 0]);

$helper = $adminSrc . '/Helper/PackageHelper.php';
require_once $helper;
$map = $installed
    ? PackageHelper::enumerateShippedFiles(installRoot: $docroot)
    : PackageHelper::enumerateFromPackage(packageRoot: $component);
$languageFiles = [];

foreach ($map as $live => $info) {
    $path = (string) ($info['repo'] ?? $live);

    if (str_ends_with($path, '.ini') && str_contains($path, '/en-GB/')) {
        $languageFiles[$path] = (string) $info['abs'];
    }
}

ksort($languageFiles);
$named = [];

foreach ($languageFiles as $path => $abs) {
    foreach (parse_ini_file($abs, false, INI_SCANNER_RAW) ?: [] as $key => $text) {
        if (preg_match_all(VARIABLE_IN_TEXT, (string) $text, $found) > 0) {
            $named[] = $path . ' ' . $key . ': ' . implode(', ', $found[0]);
        }
    }
}

$check('[SV1] the package\'s en-GB files are read: the component\'s, each module\'s and the plugins\'', [
    \count(array_filter(array_keys($languageFiles), static fn (string $path): bool => str_ends_with($path, '/com_alfa.ini'))) >= 2,
    array_values(array_filter(array_map(
        static fn (string $module): ?string => array_filter(array_keys($languageFiles), static fn (string $path): bool => str_ends_with($path, '/' . $module . '.ini')) === [] ? $module : null,
        array_column($styleForms, 'module'),
    ))),
    \count(array_filter(array_keys($languageFiles), static fn (string $path): bool => str_starts_with($path, 'plugins/'))) > 5,
], [true, [], true]);
$check('[SV1] ★ no string of them names a CSS variable (' . \count($languageFiles) . ' files)', $named, []);

// SV2
echo "SV2 each style setting names its variables in its XML\n";
$attributes = [];
$types = [];
$folders = [];
$wantFolders = [];

foreach ($styleForms as $id => $form) {
    foreach ($form['fields'] as $name => $variables) {
        [$field] = $element($form, $name);
        $attributes[$id . ' ' . $name] = $field === null ? null : array_map('trim', explode(',', (string) $field['cssvariables']));
        $types[$id . ' ' . $name] = $field === null ? null : (string) $field['type'];
        $folders[$id . ' ' . $name] = $field === null ? null : (string) $field['layoutIncludePath'];
        $wantFolders[$id . ' ' . $name] = ROW_FOLDERS[$id];
    }
}

$want = [];

foreach ($styleForms as $id => $form) {
    foreach ($form['fields'] as $name => $variables) {
        $want[$id . ' ' . $name] = $variables;
    }
}

$check('[SV2] ★ each setting\'s XML names the variables it stands for (' . \count($want) . ' settings)', $attributes, $want);
sort($types);
$check('[SV2] each is Joomla\'s own type: a colour or a number', array_values(array_unique($types)), ['color', 'number']);
$check('[SV2] ★ each asks for its row from the line\'s folder: the component\'s for the Alfa modules, its own for Easy Articles', $folders, $wantFolders);
$others = [];

foreach ($styleForms as $id => $form) {
    $xml = simplexml_load_file($formFile($form));

    foreach ($xml->xpath('//field[@cssvariables or @layoutIncludePath]') as $field) {
        if (!isset($form['fields'][(string) $field['name']])) {
            $others[] = $id . ' ' . $field['name'];
        }
    }
}

$check('[SV2] no other field of those forms is one, so the table is the whole list', $others, []);

// SV3
echo "SV3 each setting's row: the description, then its variables on a line of their own\n";
$rows = [];
$classes = [];
$descriptions = [];

foreach ($styleForms as $id => $form) {
    $loaded = $loadForm($form);

    foreach ($form['fields'] as $name => $variables) {
        [, $group] = $element($form, $name);
        $field = $loaded->getField($name, $group);

        if ($field === false) {
            $rows[$id . ' ' . $name] = 'not in the form';

            continue;
        }

        $classes[$field::class] = true;
        $drawn = $read($field->renderField());
        $descriptions[$id . ' ' . $name] = $drawn['description'];
        $rows[$id . ' ' . $name] = [
            'line' => $drawn['line'],
            'codes' => $drawn['codes'],
            'sameClassAsDescription' => $drawn['lineClass'] === $drawn['descriptionClass'],
            'afterDescription' => $drawn['lineAfterDescription'],
            'outsideDescription' => $drawn['lineOutsideDescription'],
        ];
    }
}

$wantRows = [];

foreach ($want as $key => $variables) {
    $wantRows[$key] = [
        'line' => 'CSS: ' . implode(', ', $variables),
        'codes' => $variables,
        'sameClassAsDescription' => true,
        'afterDescription' => true,
        'outsideDescription' => true,
    ];
}

$check('[SV3] ★ each setting\'s row shows "CSS: --name" on a line of its own after its description, with its classes, the names as code', $rows, $wantRows);
ksort($classes);
$check('[SV3] the fields are Joomla\'s own colour and number fields, no type of the component\'s', array_keys($classes), [\Joomla\CMS\Form\Field\ColorField::class, \Joomla\CMS\Form\Field\NumberField::class]);
$check('[SV3] each description is drawn, and in plain words: no variable in it', [
    array_keys(array_filter($descriptions, static fn (?string $text): bool => $text === null || $text === '')),
    array_keys(array_filter($descriptions, static fn (?string $text): bool => preg_match(VARIABLE_IN_TEXT, (string) $text) === 1)),
], [[], []]);
$check('[SV3] with the inline help on, the line hides and shows with the description (Joomla\'s classes)', $read($loadForm($styleForms['mod_alfa_catalog'])->getField('style_accent', 'params')->renderField())['lineClass'], 'hide-aware-inline-help d-none');
$check('[SV3] without it, the line shows as the description does, with no class', $read($loadForm($styleForms['mod_alfa_cart'], false)->getField('style_radius', 'params')->renderField())['lineClass'], '');

/**
 * The same Joomla field as Joomla draws it and with the line asked for from a folder: their rows, by folder ('' for
 * Joomla's own).
 */
$pair = static function (string $type, string $variables): array {
    $rows = [];

    foreach (['', ...array_values(array_unique(ROW_FOLDERS))] as $folder) {
        $attribute = $folder === '' ? '' : ' cssvariables="' . $variables . '" layoutIncludePath="' . $folder . '"';
        $form = new Form('style-variables-pair-' . $type . '-' . md5($folder), ['control' => 'jform']);
        $form->load('<form><config><inlinehelp button="show"/></config><fieldset name="style">'
            . '<field name="look" type="' . $type . '" label="COM_ALFA_FORM_LBL_LABEL_BG" description="COM_ALFA_FORM_DESC_LABEL_BG"' . $attribute . ' showon="other:1"/>'
            . '<field name="other" type="text"/></fieldset></form>');
        $rows[$folder] = $form->getField('look')->renderField();
    }

    return $rows;
};
$colourRows = $pair('color', '--alfa-label-bg');
$numberRows = $pair('number', '--alfa-cart-radius');
$core = ROW_FOLDERS['mod_alfa_catalog'];
$own = ROW_FOLDERS['mod_easy_articles'];
$withoutLine = static fn (string $html): string => (string) preg_replace('~\s*<div class="hide-aware-inline-help d-none">\s*<small class="form-text">CSS: .*?</small>\s*</div>~s', '', $html);
$squash = static fn (string $html): string => trim((string) preg_replace('/>\s+</', '><', preg_replace('/\s+/', ' ', $html)));
$check('[SV3] ★ the row is Joomla\'s own, markup and classes, a showon included: only the line is added (a colour and a number)', [
    $squash($withoutLine($colourRows[$core])) === $squash($colourRows['']),
    $squash($withoutLine($numberRows[$core])) === $squash($numberRows['']),
    $colourRows[$core] !== $colourRows[''],
    str_contains($numberRows[$core], '<code>--alfa-cart-radius</code>'),
], [true, true, true, true]);

$plainForm = new Form('style-variables-plain', ['control' => 'jform']);
$plainForm->load('<form><fieldset name="style">'
    . '<field name="plain" type="color" description="COM_ALFA_FORM_DESC_LABEL_BG" layoutIncludePath="' . $core . '"/>'
    . '<field name="joomla" type="color" description="COM_ALFA_FORM_DESC_LABEL_BG"/>'
    . '<field name="odd" type="color" description="COM_ALFA_FORM_DESC_LABEL_BG" layoutIncludePath="' . $core . '" cssvariables=" --good-name ,--Bad,color:red,--a--b,--x;},--, --two-2"/>'
    . '<field name="ownodd" type="color" description="COM_ALFA_FORM_DESC_LABEL_BG" layoutIncludePath="' . $own . '" cssvariables=" --good-name ,--Bad,color:red,--a--b,--x;},--, --two-2"/>'
    . '</fieldset></form>');
$check('[SV3] a field that asks for the line\'s row and names no variable draws as Joomla\'s own field', [
    str_contains($plainForm->getField('plain')->renderField(), 'CSS:'),
    $squash(str_replace(['jform_plain', 'jform[plain]'], ['jform_joomla', 'jform[joomla]'], $plainForm->getField('plain')->renderField())) === $squash($plainForm->getField('joomla')->renderField()),
], [false, true]);
$check('[SV3] a name that is no CSS variable\'s is not shown: two hyphens, then lower case letters, digits and single hyphens (both folders)', [
    $read($plainForm->getField('odd')->renderField())['codes'],
    $read($plainForm->getField('ownodd')->renderField())['codes'],
], [['--good-name', '--two-2'], ['--good-name', '--two-2']]);

$lineLayout = (string) file_get_contents($adminLayouts . '/form/cssvariables.php');
$rowLayout = (string) file_get_contents($adminLayouts . '/cssline/joomla/form/renderfield.php');
$check('[SV3] the line\'s words are code: no language string in its layout, "CSS:" written there once', [
    preg_match('/Text::|Language|->_\(/', $lineLayout),
    substr_count($lineLayout, '<small class="form-text">CSS: '),
    preg_match('/Text::|->_\(/', $rowLayout),
], [0, 1, 0]);
$lineOf = static fn (array $data): string => (new FileLayout('form.cssvariables', null, ['component' => 'com_alfa', 'client' => 1]))->render($data);
$check('[SV3] the layout draws the names it is given, a list or a text apart by commas, keeps only CSS variables\' names, and draws nothing for none', [
    $lineOf(['variables' => ['--a', '<b>', '--c-2'], 'class' => '']),
    $lineOf(['variables' => ' --a , x"y,--c-2', 'class' => 'one "two"']),
    $lineOf(['variables' => [], 'class' => 'x']),
    $lineOf(['variables' => '<b>', 'class' => 'x']),
], [
    "<div>\n    <small class=\"form-text\">CSS: <code>--a</code>, <code>--c-2</code></small>\n</div>\n",
    "<div class=\"one &quot;two&quot;\">\n    <small class=\"form-text\">CSS: <code>--a</code>, <code>--c-2</code></small>\n</div>\n",
    '',
    '',
]);

// SV4
echo "SV4 each setting's variable is the one its CSS reads\n";

/**
 * The variables a dispatcher writes and the setting each is written from: a list ('--name' => 'setting'), a value
 * read in the same line ('--name' => ... ->get('setting')), or a value read into a variable of the method on a line of
 * its own first.
 *
 * @return list<string> "--name setting" each.
 */
$written = static function (string $source): array {
    $pairs = [];
    preg_match_all("/'(--[a-z0-9-]+)'\s*=>\s*'([A-Za-z_]+)'/", $source, $listed, PREG_SET_ORDER);
    preg_match_all("/'(--[a-z0-9-]+)'\s*=>[^\n]*->get\('([A-Za-z_]+)'/", $source, $inline, PREG_SET_ORDER);

    foreach ([...$listed, ...$inline] as [, $variable, $setting]) {
        $pairs[] = $variable . ' ' . $setting;
    }

    preg_match_all('/\$(\w+)\s*=[^;\n]*->get\(\'([A-Za-z_]+)\'[^;\n]*;/', $source, $assigned, PREG_SET_ORDER);

    foreach ($assigned as [, $local, $setting]) {
        // In a list, in a heredoc, or as text joined to the value (after a declaration that ends in the same text).
        preg_match_all('/(--[a-z0-9-]+)\s*:\s*\{\$' . $local . '\}|\'(--[a-z0-9-]+)\'\s*=>\s*\$' . $local . '\b|\';?(--[a-z0-9-]+):\'\s*\.\s*\$' . $local . '\b/', $source, $uses, PREG_SET_ORDER);

        foreach ($uses as $use) {
            $pairs[] = ($use[1] ?: ($use[2] ?? '') ?: ($use[3] ?? '')) . ' ' . $setting;
        }
    }

    return array_values(array_unique($pairs));
};

$reads = [];
$pairs = [];
$darkRead = [];

foreach ($styleForms as $id => $form) {
    $dispatcher = (string) file_get_contents($moduleFile($form['module'], 'src/Dispatcher/Dispatcher.php'));
    $css = $dispatcher;

    foreach (glob($moduleFile($form['module'], 'media/css') . '/*.css') ?: [] as $file) {
        if (!str_contains(basename($file), '.min.')) {
            $css .= (string) file_get_contents($file);
        }
    }

    $writtenPairs = $written($dispatcher);
    // A list of variables and settings is read a second time for the dark look, each setting with its suffix.
    $listReadDark = (bool) preg_match('/\$param\s*\.\s*(\'_dark\'|\$suffix)/', $dispatcher) && str_contains($dispatcher, "'_dark'");

    foreach ($form['fields'] as $name => $variables) {
        $base = preg_replace('/_dark$/', '', $name);

        foreach ($variables as $variable) {
            $reads[$id . ' ' . $name . ' ' . $variable] = str_contains($css, 'var(' . $variable . ')') || str_contains($css, 'var(' . $variable . ',');
            $pairs[$id . ' ' . $name . ' ' . $variable] = \in_array($variable . ' ' . $base, $writtenPairs, true);

            if ($name !== $base) {
                $listed = preg_match("/'" . preg_quote($variable, '/') . "'\s*=>\s*'" . $base . "'/", $dispatcher) === 1;
                $darkRead[$id . ' ' . $name] = ($listReadDark && $listed) || preg_match("/->get\(\s*'" . $name . "'/", $dispatcher) === 1;
            }
        }
    }
}

$check('[SV4] ★ each module setting\'s variable is read by the module\'s stylesheet or the rule its dispatcher writes', array_keys(array_filter($reads, static fn (bool $read): bool => !$read)), []);
$check('[SV4] ★ and its dispatcher writes that variable from that setting (' . \count($pairs) . ' pairs)', array_keys(array_filter($pairs, static fn (bool $paired): bool => !$paired)), []);
$check('[SV4] each dark twin is read too, through the same list', array_keys(array_filter($darkRead, static fn (bool $read): bool => !$read)), []);

// SV5
echo "SV5 every Style tab setting with a variable shows the line\n";
$missing = [];
$unread = [];

foreach ($styleForms as $id => $form) {
    $xml = simplexml_load_file($formFile($form));
    $tab = [];

    foreach ($xml->xpath('//fieldset[@name="' . $form['fieldset'] . '"]//field[@name]') as $field) {
        $tab[(string) $field['name']] = array_filter(array_map('trim', explode(',', (string) $field['cssvariables'])));
    }

    $dispatcher = (string) file_get_contents($moduleFile($form['module'], 'src/Dispatcher/Dispatcher.php'));
    $css = $dispatcher;

    foreach (glob($moduleFile($form['module'], 'media/css') . '/*.css') ?: [] as $file) {
        if (!str_contains(basename($file), '.min.')) {
            $css .= (string) file_get_contents($file);
        }
    }

    foreach ($written($dispatcher) as $pair) {
        [$variable, $setting] = explode(' ', $pair);

        if (!isset($tab[$setting])) {
            continue;
        }

        $isRead = str_contains($css, 'var(' . $variable . ')') || str_contains($css, 'var(' . $variable . ',');

        foreach ([$setting, $setting . '_dark'] as $name) {
            if (!isset($tab[$name])) {
                continue;
            }

            if (!$isRead) {
                $unread[] = $id . ' ' . $name . ' ' . $variable;

                if ($tab[$name] !== []) {
                    $missing[] = $id . ' ' . $name . ' shows ' . $variable . ', which nothing reads';
                }
            } elseif (!\in_array($variable, $tab[$name], true)) {
                $missing[] = $id . ' ' . $name . ' ' . $variable;
            }
        }
    }
}

$check('[SV5] ★ every Style tab setting written to a variable the CSS reads shows that variable', $missing, []);
$check('[SV5] ★ no Style tab setting is written to a variable nothing reads', array_values(array_unique($unread)), []);

// SV6
echo "SV6 the card look editors draw the same line\n";
$editors = [];

// The catalogue's editor draws the component's line layout; Easy Articles' draws its own, made once for the layout.
$editorLines = [
    'mod_alfa_catalog' => "~^<\\?php echo LayoutHelper::render\\('form\\.cssvariables', \\['variables' => \\\$setting\\['variables'\\], 'class' => 'hide-aware-inline-help d-none'\\], null, \\['component' => 'com_alfa', 'client' => 1\\]\\); \\?>~",
    'mod_easy_articles' => "~^<\\?php echo \\\$line->render\\(\\['variables' => \\\$setting\\['variables'\\], 'class' => 'hide-aware-inline-help d-none'\\]\\); \\?>~",
];

foreach (['mod_alfa_catalog' => 'MOD_ALFA_CATALOG_LOOK_VARIABLES', 'mod_easy_articles' => 'MOD_EASY_ARTICLES_LOOK_VARIABLES'] as $module => $oldKey) {
    $layout = (string) file_get_contents($moduleFile($module, 'layouts/field/cardlook.php'));
    $description = preg_match('~<small class="form-text">\s*<\?php echo \$esc\(\$setting\[\'description\'\]\); \?>\s*</small>\s*</div>\s*(.{0,300})~s', $layout, $found) === 1 ? $found[1] : '';
    $editors[$module] = [
        'descriptionAlone' => $description !== '',
        'lineAfterIt' => (bool) preg_match($editorLines[$module], $description),
        'oldWordsGone' => !str_contains($layout, $oldKey) && !\array_key_exists($oldKey, parse_ini_file($moduleFile($module, 'language/en-GB/' . $module . '.ini'), false, INI_SCANNER_RAW) ?: []),
    ];
}

$check('[SV6] Easy Articles\' editor makes its line from its own layout folder', preg_match("~\\\$line = new FileLayout\\('field\\.cssvariables', JPATH_ROOT \\. '/modules/mod_easy_articles/layouts'\\);~", (string) file_get_contents($moduleFile('mod_easy_articles', 'layouts/field/cardlook.php'))), 1);

$check('[SV6] ★ each card look setting: its description alone, then the variables\' line, the same layout and classes', $editors, [
    'mod_alfa_catalog' => ['descriptionAlone' => true, 'lineAfterIt' => true, 'oldWordsGone' => true],
    'mod_easy_articles' => ['descriptionAlone' => true, 'lineAfterIt' => true, 'oldWordsGone' => true],
]);

// SV7
echo "SV7 the component's own forms show no CSS line\n";
$styled = [];
$formFiles = array_merge(glob($formsDir . '/*.xml') ?: [], glob($siteForms . '/*.xml') ?: [], [$configFile]);

foreach ($formFiles as $file) {
    foreach (simplexml_load_file($file)->xpath('//field') as $field) {
        if (isset($field['cssvariables']) || str_contains((string) $field['layoutIncludePath'], 'cssline')) {
            $styled[] = basename($file) . ' ' . $field['name'];
        }
    }
}

$check('[SV7] ★ no form of the component names a CSS variable or asks for the line\'s row (' . \count($formFiles) . ' forms)', $styled, []);
$colours = [];

foreach (COMPONENT_COLOURS as $file => $names) {
    $form = ['file' => $file];
    $loaded = $loadForm($form);

    foreach ($names as $name) {
        [, $group] = $element($form, $name);
        $field = $loaded->getField($name, $group);
        $html = $field === false ? '' : $field->renderField();
        $drawn = $read($html);
        $colours[$file . ' ' . $name] = [
            'type' => $field === false ? null : $field::class,
            'cssLine' => str_contains($html, 'CSS:'),
            'plainWords' => $drawn['description'] !== null && $drawn['description'] !== '' && preg_match(VARIABLE_IN_TEXT, $drawn['description']) === 0,
        ];
    }
}

$check('[SV7] ★ a label\'s and a discount badge\'s colours draw as Joomla\'s own colour field: plain words, no CSS line', $colours, array_fill_keys(array_keys($colours), ['type' => \Joomla\CMS\Form\Field\ColorField::class, 'cssLine' => false, 'plainWords' => true]));
$check('[SV7] and they are all there: a label\'s, the new label\'s look, a product\'s own label\'s, a discount badge\'s', \count($colours), 8);
$drawing = [];
$ownLayouts = [realpath($adminLayouts . '/form/cssvariables.php'), realpath($adminLayouts . '/cssline/joomla/form/renderfield.php')];

foreach ([$adminTmpl, $adminLayouts, $siteTmpl, $siteLayouts] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php' || \in_array($file->getRealPath(), $ownLayouts, true)) {
            continue;
        }

        if (preg_match('/form\.cssvariables|cssline/', (string) file_get_contents($file->getPathname())) === 1) {
            $drawing[] = substr($file->getPathname(), \strlen($component) + 1);
        }
    }
}

$check('[SV7] none of the component\'s screens or layouts draws the line (the two that are the line excepted)', $drawing, []);

// SV8
echo "SV8 the component knows no module, and Easy Articles needs nothing of Alfa Commerce for its line\n";
/** A module's name, its folder's or its class's, in any spelling the package uses. */
const MODULE_NAME = '/mod_(?:alfa_[a-z]+|easy_articles)|Alfa ?(?:Catalog|Cart|Filters|Search)\b|Easy ?Articles|easy-articles|alfa-(?:catalog|cart|filters|search)\b|card look/i';
$coreLine = [
    'form/cssvariables.php' => (string) file_get_contents($adminLayouts . '/form/cssvariables.php'),
    'cssline/joomla/form/renderfield.php' => (string) file_get_contents($adminLayouts . '/cssline/joomla/form/renderfield.php'),
];
$check('[SV8] the judge finds a module named in a sentence, and nothing in the component\'s own words', [
    preg_match(MODULE_NAME, 'drawn by the Alfa Catalog module'),
    preg_match(MODULE_NAME, 'see mod_easy_articles/layouts'),
    preg_match(MODULE_NAME, 'a field that draws its own rows, a component\'s line layout'),
], [1, 1, 0]);
$check('[SV8] ★ the component\'s line layouts name no module', array_keys(array_filter($coreLine, static fn (string $code): bool => preg_match(MODULE_NAME, $code) === 1)), []);

$ownFiles = ['mod_easy_articles.xml' => (string) file_get_contents($moduleFile('mod_easy_articles', 'mod_easy_articles.xml'))];
$ownLayoutsDir = $moduleFile('mod_easy_articles', 'layouts');

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ownLayoutsDir, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') {
        $ownFiles['layouts/' . substr($file->getPathname(), \strlen($ownLayoutsDir) + 1)] = (string) file_get_contents($file->getPathname());
    }
}

ksort($ownFiles);
$check('[SV8] ★ Easy Articles\' manifest and layouts name no Alfa Commerce class, layout or folder (' . \count($ownFiles) . ' files)', array_keys(array_filter($ownFiles, static fn (string $code): bool => preg_match('~com_alfa|Alfa\\\\Component|form\.cssvariables|addfieldprefix="Alfa~', $code) === 1)), []);
$check('[SV8] its line\'s two layouts are there: the row and the line', [
    isset($ownFiles['layouts/cssline/joomla/form/renderfield.php']),
    isset($ownFiles['layouts/field/cssvariables.php']),
], [true, true]);

// The same row through each folder: the same markup, Easy Articles' line as the component's.
$check('[SV8] ★ Easy Articles\' row draws the same markup as the component\'s (a colour and a number)', [
    $colourRows[$own] === $colourRows[$core],
    $numberRows[$own] === $numberRows[$core],
    $read($colourRows[$own])['codes'],
], [true, true, ['--alfa-label-bg']]);
$check('[SV8] and its line layout draws what the component\'s draws, for a list and for a text', [
    (new FileLayout('field.cssvariables', $ownLayoutsDir))->render(['variables' => ['--a', '<b>', '--c-2'], 'class' => '']) === $lineOf(['variables' => ['--a', '<b>', '--c-2'], 'class' => '']),
    (new FileLayout('field.cssvariables', $ownLayoutsDir))->render(['variables' => ' --a , x"y,--c-2', 'class' => 'one "two"']) === $lineOf(['variables' => ' --a , x"y,--c-2', 'class' => 'one "two"']),
    (new FileLayout('field.cssvariables', $ownLayoutsDir))->render(['variables' => [], 'class' => 'x']),
], [true, true, '']);

// With Alfa Commerce off, as on a site without it: Joomla finds none of its layouts. The Alfa modules' rows lose the
// line (they use the component's piece); Easy Articles' rows keep theirs.
Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 0, 'params' => '{}'])]);
$without = [];

foreach (['mod_alfa_cart' => 'style_radius', 'mod_easy_articles' => 'style_accent'] as $id => $name) {
    [, $group] = $element($styleForms[$id], $name);
    $without[$id] = $read($loadForm($styleForms[$id])->getField($name, $group)->renderField())['codes'];
}

Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
$check('[SV8] ★ with Alfa Commerce off, an Alfa module\'s row has no line and Easy Articles\' row keeps its own', $without, [
    'mod_alfa_cart' => [],
    'mod_easy_articles' => ['--mod-easy-articles-accent'],
]);

// SV9
echo "SV9 each style setting's chain: the variable, the rule that paints with it, the markup it reaches\n";

/** A selector list's selectors, apart at the commas outside parentheses and brackets. */
$selectorsOf = static function (string $list): array {
    $out = [];
    $depth = 0;
    $current = '';

    foreach (str_split($list) as $char) {
        $depth += ($char === '(' || $char === '[') ? 1 : (($char === ')' || $char === ']') ? -1 : 0);

        if ($char === ',' && $depth === 0) {
            $out[] = trim($current);
            $current = '';

            continue;
        }

        $current .= $char;
    }

    $out[] = trim($current);

    return array_values(array_filter($out, static fn (string $selector): bool => $selector !== ''));
};

/** A selector's compounds, apart at its combinators outside parentheses and brackets, in order. */
$compoundsOf = static function (string $selector): array {
    $selector = trim((string) preg_replace('/\s*([>+~])\s*/', '$1', (string) preg_replace('/\s+/', ' ', $selector)));
    $out = [];
    $depth = 0;
    $current = '';

    foreach (str_split($selector) as $char) {
        $depth += ($char === '(' || $char === '[') ? 1 : (($char === ')' || $char === ']') ? -1 : 0);

        if ($depth === 0 && \in_array($char, [' ', '>', '+', '~'], true)) {
            if ($current !== '') {
                $out[] = $current;
            }

            $current = '';

            continue;
        }

        $current .= $char;
    }

    if ($current !== '') {
        $out[] = $current;
    }

    return $out;
};

/** The classes a compound asks of the page: its own and those of :is(), :where() and :has(), not those of :not(). */
$classesOf = static function (string $compound): array {
    $compound = (string) preg_replace('/\[[^\]]*\]/', '', $compound);
    $compound = (string) preg_replace('/:not\((?:[^()]|\([^()]*\))*\)/', '', $compound);
    preg_match_all('/\.(-?[_a-zA-Z][\w-]*)/', $compound, $found);

    return $found[1];
};

/** A selector's weight as the cascade reads it: ids, classes (with attributes and pseudo-classes), types. */
$weightOf = static function (string $selector) use (&$weightOf, $selectorsOf): array {
    $weight = [0, 0, 0];

    while (preg_match('/:(where|is|not|has)\(/', $selector, $found, PREG_OFFSET_CAPTURE) === 1) {
        $start = $found[0][1];
        $open = $start + \strlen($found[0][0]) - 1;
        $depth = 0;

        for ($at = $open; $at < \strlen($selector); $at++) {
            if ($selector[$at] === '(') {
                $depth++;
            } elseif ($selector[$at] === ')' && --$depth === 0) {
                break;
            }
        }

        if ($found[1][0] !== 'where') {
            $most = [0, 0, 0];

            foreach ($selectorsOf(substr($selector, $open + 1, $at - $open - 1)) as $argument) {
                $most = max($most, $weightOf($argument));
            }

            $weight = [$weight[0] + $most[0], $weight[1] + $most[1], $weight[2] + $most[2]];
        }

        $selector = substr($selector, 0, $start) . ' ' . substr($selector, $at + 1);
    }

    $selector = (string) preg_replace('/\[[^\]]*\]/', '.attribute', $selector);

    return [
        $weight[0] + preg_match_all('/#[\w-]+/', $selector),
        $weight[1] + preg_match_all('/\.[\w-]+/', $selector) + preg_match_all('/(?<!:):[\w-]+/', $selector),
        $weight[2] + preg_match_all('/::[\w-]+/', $selector) + preg_match_all('/(?:^|[\s>+~])[a-zA-Z][\w-]*/', $selector),
    ];
};

/**
 * A module's rules as the page gets them, comments set aside: its stylesheets (not its edit screen's) and the rules
 * its dispatcher writes as CSS text, the instance's class read as the module's root. A rule inside an at-rule is read
 * as its own, a keyframes block's steps with it.
 *
 * @return list<array{selector: string, declarations: list<array{0: string, 1: string}>}>
 */
$rulesOf = static function (string $module) use ($moduleFile): array {
    $css = '';

    foreach (glob($moduleFile($module, 'media/css') . '/*.css') ?: [] as $file) {
        if (!str_contains(basename($file), '.min.') && !str_contains(basename($file), 'editor')) {
            $css .= (string) file_get_contents($file) . "\n";
        }
    }

    preg_match_all('/<<<CSS\n(.*?)\n\s*CSS\)/s', (string) file_get_contents($moduleFile($module, 'src/Dispatcher/Dispatcher.php')), $written);

    foreach ($written[1] as $text) {
        $css .= str_replace('{$instanceClass}', '.' . ROOTS[$module], (string) preg_replace('/\{\$(?!instanceClass)\w+\}/', '0', $text)) . "\n";
    }

    preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) preg_replace('~/\*.*?\*/~s', '', $css), $found, PREG_SET_ORDER);
    $rules = [];

    foreach ($found as [, $selector, $body]) {
        $declarations = [];

        foreach (explode(';', $body) as $declaration) {
            if (str_contains($declaration, ':')) {
                [$property, $value] = explode(':', $declaration, 2);
                $declarations[] = [trim($property), trim($value)];
            }
        }

        $rules[] = ['selector' => trim((string) preg_replace('/\s+/', ' ', $selector)), 'declarations' => $declarations];
    }

    return $rules;
};

/**
 * What a module draws, as text to find a class in: its templates, its scripts, its code (not its edit screen's fields,
 * nor the code that writes its CSS), the values of its settings' choices (a template prints some as classes), and for
 * the Alfa modules the shop's layouts they draw their products with.
 */
$markupOf = static function (string $module) use ($moduleFile, $siteLayouts): string {
    $text = '';
    $folders = [$moduleFile($module, 'tmpl'), $moduleFile($module, 'media/js'), $moduleFile($module, 'src')];

    if (str_starts_with($module, 'mod_alfa_')) {
        $folders[] = $siteLayouts;
    }

    foreach ($folders as $folder) {
        if (!is_dir($folder)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = $file->getPathname();

            if (str_contains($file->getFilename(), '.min.') || preg_match('/\.(php|js)$/', $path) !== 1
                || \in_array($file->getFilename(), ['Dispatcher.php', 'CardLook.php'], true) || str_contains($path, '/src/Field/')) {
                continue;
            }

            $text .= (string) file_get_contents($path) . "\n";
        }
    }

    foreach (simplexml_load_file($moduleFile($module, $module . '.xml'))->xpath('//field/option[@value]') as $option) {
        $text .= ' ' . (string) $option['value'];
    }

    return $text;
};

/** Whether a module's markup draws a class: written whole, or made of a fixed part and a value the template names. */
$draws = static function (string $class, string $markup): bool {
    if (preg_match('/(?<![\w-])' . preg_quote($class, '/') . '(?![\w-])/', $markup) === 1) {
        return true;
    }

    return preg_match('/^(.+-)([a-z]+)$/', $class, $parts) === 1
        && preg_match('/(?<![\w-])' . preg_quote($parts[1], '/') . '<\?(?:php|=)/', $markup) === 1
        && str_contains($markup, "'" . $parts[2] . "'");
};

$unpainted = [];
$heavier = [];
$below = [];
$rootAsked = [];
$sheets = [];
$markups = [];

foreach ($styleForms as $id => $form) {
    $module = $form['module'];
    $root = ROOTS[$module];
    $sheets[$module] = $rules = $rulesOf($module);
    $markups[$module] = $markup = $markupOf($module);
    // Which variables a variable feeds (a variable declared from it), and the selectors that paint with it.
    $feeds = [];
    $paints = [];

    foreach ($rules as $rule) {
        foreach ($rule['declarations'] as [$property, $value]) {
            preg_match_all('/var\(\s*(--[\w-]+)/', $value, $references);

            foreach ($references[1] as $reference) {
                if (str_starts_with($property, '--')) {
                    $feeds[$reference][] = $property;
                } else {
                    $paints[$reference][] = $rule['selector'];
                }
            }
        }
    }

    $variables = [];

    foreach ($form['fields'] as $name => $names) {
        if (!str_ends_with($name, '_dark')) {
            foreach ($names as $variable) {
                $variables[$variable][] = $name;
            }
        }
    }

    foreach ($variables as $variable => $settings) {
        // From the variable through the variables it feeds, to every rule that paints with one of them.
        $reached = [$variable => true];
        $queue = [$variable];

        while ($queue !== []) {
            foreach ($feeds[array_shift($queue)] ?? [] as $next) {
                if (!isset($reached[$next])) {
                    $reached[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        $drawn = false;

        foreach (array_keys($reached) as $token) {
            foreach ($paints[$token] ?? [] as $selectorList) {
                foreach ($selectorsOf($selectorList) as $selector) {
                    $classes = array_merge(...array_map($classesOf, $compoundsOf($selector) ?: ['']));

                    if (\in_array($root, $classes, true) && array_filter($classes, static fn (string $class): bool => !$draws($class, $markup)) === []) {
                        $drawn = true;
                    }
                }
            }
        }

        if (!$drawn) {
            $unpainted[] = $id . ' ' . implode('/', $settings) . ' ' . $variable;
        }

        // Where the stylesheet sets the variable itself: on the root, no heavier than the dispatcher's rule.
        foreach ($rules as $rule) {
            foreach ($rule['declarations'] as [$property]) {
                if ($property !== $variable) {
                    continue;
                }

                foreach ($selectorsOf($rule['selector']) as $selector) {
                    $compounds = $compoundsOf($selector);

                    if (!\in_array($root, $classesOf((string) end($compounds)), true)) {
                        $below[] = $id . ' ' . $variable . ' set by ' . $selector;

                        continue;
                    }

                    $most = str_contains($selector, 'data-theme') ? [0, 4, 0] : [0, 1, 0];

                    if ($weightOf($selector) > $most) {
                        $heavier[] = $id . ' ' . $variable . ' set by ' . $selector . ' ' . json_encode($weightOf($selector));
                    }
                }
            }
        }
    }

    // A class only the root carries is asked joined to the root, never on an element inside it.
    if (isset(ROOT_ONLY[$module])) {
        $only = ROOT_ONLY[$module]['classes'];

        foreach (ROOT_ONLY[$module]['choices'] as $choice) {
            foreach (simplexml_load_file($moduleFile($module, $module . '.xml'))->xpath('//field[@name="' . $choice . '"]/option[@value]') as $option) {
                $only[] = (string) $option['value'];
            }
        }

        foreach ($rules as $rule) {
            foreach ($selectorsOf($rule['selector']) as $selector) {
                $compounds = $compoundsOf($selector);
                $at = null;

                foreach ($compounds as $index => $compound) {
                    if ($at === null && \in_array($root, $classesOf($compound), true)) {
                        $at = $index;
                    }
                }

                foreach (\array_slice($compounds, ($at ?? -1) + 1) as $compound) {
                    if (array_intersect($only, $classesOf($compound)) !== []) {
                        $rootAsked[] = $id . ' ' . $selector;
                    }
                }
            }
        }
    }
}

$check('[SV9] ★ each setting\'s variable reaches a rule that paints with it (through the stylesheet\'s own variables), and that rule asks only for classes the module draws', $unpainted, []);
$check('[SV9] ★ where a stylesheet sets a setting\'s variable on the module\'s root, it weighs no more than the dispatcher\'s rule: (0,1,0) light, (0,4,0) dark, a tie going to the dispatcher\'s, written after', $heavier, []);
$check('[SV9] ★ no rule sets a setting\'s variable on an element inside the module, where it would hide the setting', $below, []);
$check('[SV9] ★ no rule asks for a class only the module\'s root carries on an element inside it', array_values(array_unique($rootAsked)), []);

/** Whether some rule of a module asks for these classes on one element. */
$joined = static function (string $module, array $classes) use (&$sheets, $selectorsOf, $compoundsOf, $classesOf): bool {
    foreach ($sheets[$module] as $rule) {
        foreach ($selectorsOf($rule['selector']) as $selector) {
            foreach ($compoundsOf($selector) as $compound) {
                if (array_diff($classes, $classesOf($compound)) === []) {
                    return true;
                }
            }
        }
    }

    return false;
};
$optionsOf = static fn (string $module, string $field): array => array_map('strval', array_column(array_map(static fn (\SimpleXMLElement $option): array => ['value' => (string) $option['value']], simplexml_load_file($moduleFile($module, $module . '.xml'))->xpath('//field[@name="' . $field . '"]/option[@value]')), 'value'));
$choices = [];

foreach (['mod_alfa_cart animation' => ['mod-alfa-cart'], 'mod_alfa_filters animation' => ['filters-offcanvas'], 'mod_alfa_filters fixed_pos' => ['mod-alfa-filters-wrapper', 'filters-fixed']] as $setting => $with) {
    [$module, $field] = explode(' ', $setting);

    foreach ($optionsOf($module, $field) as $value) {
        $choices[$setting . ' ' . $value] = $joined($module, [...$with, $value]);
    }
}

$check('[SV9] ★ each choice printed as a class has its rules, joined to the element it is printed on (the cart\'s and the filters panel\'s opening effects, the floating button\'s positions)', array_keys(array_filter($choices, static fn (bool $found): bool => !$found)), []);
$check('[SV9] and the lists are read: four opening effects each, six positions', \count($choices), 14);

$filtersDispatcher = (string) file_get_contents($moduleFile('mod_alfa_filters', 'src/Dispatcher/Dispatcher.php'));
preg_match_all("/=> '([a-z-]+) [0-9.]+s /", $filtersDispatcher, $animations);
$keyframes = array_values(array_filter(array_map(static fn (array $rule): string => $rule['selector'], $sheets['mod_alfa_filters']), static fn (string $selector): bool => str_starts_with($selector, '@keyframes')));
$check('[SV9] the loading animations the dispatcher names have their keyframes, and the variable is read by an animation', [
    array_values(array_filter($animations[1], static fn (string $name): bool => !str_contains(implode(' ', $keyframes) . ' ' . preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($moduleFile('mod_alfa_filters', 'media/css/filters.css'))), '@keyframes ' . $name))),
    \count($animations[1]),
    (bool) array_filter($sheets['mod_alfa_filters'], static fn (array $rule): bool => \in_array(['animation', 'var(--mod-alfa-filters-loading-animation)'], $rule['declarations'], true)),
], [[], 2, true]);
$groupIcon = (string) file_get_contents($moduleFile('mod_alfa_filters', 'tmpl/default_group_icon.php'));
$check('[SV9] each group icon but none is drawn by the icon\'s layout', array_values(array_filter($optionsOf('mod_alfa_filters', 'group_icon'), static fn (string $icon): bool => $icon !== 'none' && preg_match("/'" . $icon . "' => 'M/", $groupIcon) !== 1)), []);

// The floating button's offsets: a box is offered for the positions whose rule reads it, and only for those.
$offsets = [];

foreach ($optionsOf('mod_alfa_filters', 'fixed_pos') as $position) {
    foreach ($sheets['mod_alfa_filters'] as $rule) {
        if (str_contains($rule['selector'], '.filters-fixed.' . $position . ' ')) {
            foreach ($rule['declarations'] as [, $value]) {
                foreach (['vertical', 'horizontal'] as $axis) {
                    if (str_contains($value, 'var(--mod-alfa-filters-' . $axis . '-offset')) {
                        $offsets[$axis][] = $position;
                    }
                }
            }
        }
    }
}

$filtersXml = simplexml_load_file($moduleFile('mod_alfa_filters', 'mod_alfa_filters.xml'));
$showonOf = static fn (string $name): string => (string) ($filtersXml->xpath('//field[@name="' . $name . '"]')[0]['showon'] ?? '');
$shownFor = static function (string $showon) use ($optionsOf): array {
    if (preg_match('/fixed_pos!:([a-z,-]+)/', $showon, $not) === 1) {
        return array_values(array_diff($optionsOf('mod_alfa_filters', 'fixed_pos'), explode(',', $not[1])));
    }

    return $optionsOf('mod_alfa_filters', 'fixed_pos');
};
$check('[SV9] ★ each offset box and its unit show for the positions whose rule reads that offset, and only for those (the centre positions ignore the horizontal one)', [
    $shownFor($showonOf('offset_vertical')) === array_values(array_unique($offsets['vertical'] ?? [])),
    $shownFor($showonOf('offset_vertical_unit')) === array_values(array_unique($offsets['vertical'] ?? [])),
    $shownFor($showonOf('offset_horizontal')) === array_values(array_unique($offsets['horizontal'] ?? [])),
    $shownFor($showonOf('offset_horizontal_unit')) === array_values(array_unique($offsets['horizontal'] ?? [])),
    str_starts_with($showonOf('offset_horizontal'), 'fixed_btn:1'),
], [true, true, true, true, true]);

// The card look editors: each selector their code writes asks only for classes the cards draw.
$cardClasses = [];

foreach (['mod_alfa_catalog', 'mod_easy_articles'] as $module) {
    $code = (string) file_get_contents($moduleFile($module, 'src/Helper/CardLook.php'));
    preg_match_all("/'((?: [>.]|@)[^']*)' => \\[/", $code, $keys);
    preg_match_all("/private const (?:CARD|TRACK) = '([^']*)'/", $code, $prefixes);
    $classes = [];

    foreach ([...$keys[1], ...$prefixes[1]] as $selector) {
        foreach ($compoundsOf(str_replace('%s', '', $selector)) as $compound) {
            $classes = [...$classes, ...$classesOf($compound)];
        }
    }

    $classes = array_values(array_unique($classes));
    $cardClasses[$module] = [\count($classes) >= 5, array_values(array_filter($classes, static fn (string $class): bool => !$draws($class, $markups[$module])))];
}

$check('[SV9] ★ the card look editors\' selectors ask only for classes the cards draw', $cardClasses, ['mod_alfa_catalog' => [true, []], 'mod_easy_articles' => [true, []]]);

// A dark twin's words: the palette's (the stylesheet has a dark value) say the colour above is for light mode only, the
// parts' say it carries into dark mode.
$darkWords = [];

foreach ($styleForms as $id => $form) {
    $module = $form['module'];
    $strings = parse_ini_file($moduleFile($module, 'language/en-GB/' . $module . '.ini'), false, INI_SCANNER_RAW) ?: [];
    $darkSet = [];

    foreach ($sheets[$module] as $rule) {
        if (str_contains($rule['selector'], 'data-theme')) {
            foreach ($rule['declarations'] as [$property]) {
                $darkSet[$property] = true;
            }
        }
    }

    foreach ($form['fields'] as $name => $names) {
        if (!str_ends_with($name, '_dark')) {
            continue;
        }

        [$field] = $element($form, $name);
        $words = (string) ($strings[(string) $field['description']] ?? '');
        $own = array_filter($names, static fn (string $variable): bool => isset($darkSet[$variable])) !== [];
        $says = str_contains($words, 'as the colour above applies to light mode only') ? 'own' : (str_contains($words, 'Empty: the colour above applies to dark mode too') ? 'above' : 'neither');

        if ($says !== ($own ? 'own' : 'above')) {
            $darkWords[] = $id . ' ' . $name . ' says ' . $says;
        }
    }
}

$check('[SV9] ★ a dark twin says the colour above applies to light mode only where the stylesheet has a dark value for its variable (the palette), else that it applies to dark mode too (the parts)', $darkWords, []);

// SV10
echo "SV10 an update empties the old fixed defaults of the filters' colours, and keeps a colour of the shop's own\n";

/** The modules' table, in memory: its rows, and each update run on it. Joomla's own query builder writes them. */
final class OldDefaultsDatabase extends \Joomla\Database\Mysqli\MysqliDriver
{
    /** @var array<int, array{module: string, params: string}> */
    public array $rows = [];

    public function __construct()
    {
        parent::__construct(['prefix' => 'x_']);
    }

    public function connect()
    {
    }

    public function connected()
    {
        return true;
    }

    public function escape($text, $extra = false)
    {
        return addslashes((string) $text);
    }

    public function setQuery($query, $offset = 0, $limit = 0)
    {
        $this->sql = $query;

        return $this;
    }

    public function loadObjectList($key = '', $class = \stdClass::class)
    {
        // The rows of the modules the query names (its whereIn values).
        $asked = array_map(static fn (object $bound): mixed => $bound->value, $this->sql->getBounded());

        return array_values(array_map(
            static fn (int $id, array $row): object => (object) ['id' => $id, 'module' => $row['module'], 'params' => $row['params']],
            array_keys(array_filter($this->rows, static fn (array $row): bool => \in_array($row['module'], $asked, true))),
            array_filter($this->rows, static fn (array $row): bool => \in_array($row['module'], $asked, true)),
        ));
    }

    public function execute()
    {
        $sql = (string) $this->sql;

        if (preg_match("/^UPDATE .*SET `params` = '(.*)'\\s+WHERE `id` = (\\d+)$/s", trim($sql), $update) === 1) {
            $this->rows[(int) $update[2]]['params'] = stripslashes($update[1]);
        }

        return true;
    }
}

require_once $component . '/script.php';
$installerScript = new ReflectionClass('com_alfaInstallerScript');
$oldDefaults = [
    'checkbox_color' => '#007bff',
    'checkbox_color_before' => '#0056b3',
    'checkbox_color_disabled' => '#cccccc',
    'submit_color' => '#007bff',
    'submit_color_hover' => '#0056b3',
    'submit_color_text' => '#ffffff',
    'filter_btn_color' => '#0056b3',
    'subcategory_toggle_color' => '#0056b3',
    'subcategory_hover_toggle_color' => '#0056b3',
    'slider_color' => '#1a1a1a',
];
// A module saved with every old default as Joomla stored it (the manifest's own spelling), and the other settings.
$asStored = ['submit_color_text' => '#FFFFFF'] + $oldDefaults;
$table = new OldDefaultsDatabase();
$table->rows = [
    1 => ['module' => 'mod_alfa_filters', 'params' => json_encode($asStored + ['style_surface' => '#007bff', 'fixed_btn' => '0'])],
    2 => ['module' => 'mod_alfa_filters', 'params' => json_encode(['checkbox_color_disabled' => ' #CCCCCC ', 'slider_color' => '#1A1A1A', 'submit_color' => ' #007BFF'])],
    3 => ['module' => 'mod_alfa_filters', 'params' => json_encode(['checkbox_color_disabled' => '#aa1122', 'checkbox_color' => '#ff6600', 'slider_color' => '#1a1a1b', 'submit_color_text' => '#fff'])],
    4 => ['module' => 'mod_alfa_filters', 'params' => json_encode(['checkbox_color_disabled_dark' => '#cccccc', 'checkbox_color_dark' => '#007bff', 'slider_color_dark' => '#1a1a1a'])],
    5 => ['module' => 'mod_alfa_search', 'params' => json_encode(['checkbox_color_disabled' => '#cccccc', 'submit_color' => '#007bff'])],
    6 => ['module' => 'mod_alfa_filters', 'params' => 'not json'],
    7 => ['module' => 'mod_alfa_filters', 'params' => json_encode(['checkbox_color_disabled' => '', 'checkbox_color' => ''])],
];
$before = $table->rows;
$joomlaContainer = Factory::$container;
$updateContainer = new \Joomla\DI\Container();
$updateContainer->share('DatabaseDriver', $table);
Factory::$container = $updateContainer;

try {
    $installerScript->getMethod('dropOldDefaults')->invoke($installerScript->newInstanceWithoutConstructor());
} finally {
    Factory::$container = $joomlaContainer;
}

$after = array_map(static fn (array $row): mixed => json_decode($row['params'], true) ?? $row['params'], $table->rows);
$check('[SV10] ★ each old default is emptied, written in any case and with spaces around it; every other setting of the module stays (a palette colour equal to an old blue included)', [$after[1], $after[2]], [
    array_fill_keys(array_keys($asStored), '') + ['style_surface' => '#007bff', 'fixed_btn' => '0'],
    ['checkbox_color_disabled' => '', 'slider_color' => '', 'submit_color' => ''],
]);
$check('[SV10] ★ a colour of the shop\'s own stays (one a digit away, a short white too), the dark twins are not touched, another module is not touched, a module whose settings are no JSON is skipped, an empty one stays empty', [$table->rows[3], $table->rows[4], $table->rows[5], $table->rows[6], $table->rows[7]], [$before[3], $before[4], $before[5], $before[6], $before[7]]);
$manifestDefaults = [];

foreach (array_keys($oldDefaults) as $setting) {
    $manifestDefaults[$setting] = (string) (simplexml_load_file($moduleFile('mod_alfa_filters', 'mod_alfa_filters.xml'))->xpath('//field[@name="' . $setting . '"]')[0]['default'] ?? 'none');
}

$check('[SV10] the old defaults are the manifest\'s no more: each of those settings stores nothing by default now', [
    $installerScript->getConstant('OLD_DEFAULTS'),
    $manifestDefaults,
], [['mod_alfa_filters' => $oldDefaults], array_fill_keys(array_keys($oldDefaults), '')]);
$check('[SV10] the update runs it, with the step that drops the settings that go (the old cache settings among them)', preg_match('/\$this->retireSettings\(\$parent\);\s*\$this->dropOldDefaults\(\);/', (string) file_get_contents($component . '/script.php')), 1);

// SV11
echo "SV11 the filters' Secondary text: each of its places takes its colour, those are all the places that do, and its help names none\n";

/**
 * The places that take the filters' Secondary text, each in this suite's words, as the rules that colour it: the
 * selector's end, as the stylesheet writes it. The count of further colours is drawn by the colour field type's chip,
 * inside the module's control.
 */
$mutedPlaces = [
    'the reset links' => ['/\.af-reset-all$/', '/\.af-fieldset-header \.af-reset$/', '/\.af-price-reset$/'],
    'the arrow buttons that apply a price or a discount' => ['/\.af-price-search button\[type=\'button\'\]$/', '/\.af-discount-amount button$/', '/\.af-discount-percent button$/'],
    'the results button while it cannot be pressed' => ['/\.af-show-results:disabled$/'],
    'the message of a group\'s search that finds nothing' => ['/\.af-group-empty$/'],
    'the number beside a colour\'s swatch when it holds more colours than the swatch can show' => ['/\.af-chip-more$/'],
    'the button that opens a category\'s subcategories while its own colour is empty' => ['/\.af-toggle$/'],
];
$filtersStrings = parse_ini_file($moduleFile('mod_alfa_filters', 'language/en-GB/mod_alfa_filters.ini'), false, INI_SCANNER_RAW) ?: [];
$mutedWords = (string) ($filtersStrings[(string) $element($styleForms['mod_alfa_filters'], 'style_muted')[0]['description']] ?? '');
$chipLayout = (string) file_get_contents($pluginsDir . '/alfa-item-fields/choice/tmpl/facet-chip.php');

// The variables the setting reaches through the stylesheet's own, and the rules that take their text colour from one.
$feeds = [];

foreach ($sheets['mod_alfa_filters'] as $rule) {
    foreach ($rule['declarations'] as [$property, $value]) {
        if (str_starts_with($property, '--') && preg_match_all('/var\(\s*(--[\w-]+)/', $value, $references) > 0) {
            foreach ($references[1] as $reference) {
                $feeds[$reference][] = $property;
            }
        }
    }
}

$reached = array_fill_keys($styleForms['mod_alfa_filters']['fields']['style_muted'], true);
$queue = array_keys($reached);

while ($queue !== []) {
    foreach ($feeds[array_shift($queue)] ?? [] as $next) {
        if (!isset($reached[$next])) {
            $reached[$next] = $queue[] = $next;
        }
    }
}

// The subcategory toggle reads the setting behind its own Subcategory Toggle colour, which stores nothing by default:
// empty, the toggle shows the Secondary text.
$toggleOwn = preg_match("/'--mod-alfa-filters-subcategory-toggle-color' => trim\\(\\(string\\) \\\$params->get\\('subcategory_toggle_color', ''\\)\\)/", $filtersDispatcher) === 1
    && (bool) array_filter($sheets['mod_alfa_filters'], static fn (array $rule): bool => \in_array(['--alfa-filters-toggle-color', 'var(--mod-alfa-filters-subcategory-toggle-color, var(--alfa-filters-text-secondary))'], $rule['declarations'], true));
$coloured = [];

foreach ($sheets['mod_alfa_filters'] as $rule) {
    foreach ($rule['declarations'] as [$property, $value]) {
        if ($property !== 'color' || preg_match('/^var\(\s*(--[\w-]+)/', $value, $reference) !== 1 || !isset($reached[$reference[1]])) {
            continue;
        }

        foreach ($selectorsOf($rule['selector']) as $selector) {
            $coloured[] = $selector;
        }
    }
}

$uncoloured = [];
$undrawn = [];

foreach ($mutedPlaces as $words => $patterns) {
    foreach ($patterns as $pattern) {
        if (preg_grep($pattern, $coloured) === []) {
            $uncoloured[] = $words . ' ' . $pattern;
        }

        preg_match_all('/\.([\w-]+)/', $pattern, $classes);

        foreach ($classes[1] as $class) {
            if (!$draws($class, $markups['mod_alfa_filters']) && !$draws($class, $chipLayout)) {
                $undrawn[] = $words . ' .' . $class;
            }
        }
    }
}

$check('[SV11] ★ each place\'s rule takes its text colour from the setting (through the stylesheet\'s own variables)', $uncoloured, []);
$check('[SV11] ★ the places that take their text colour from the setting are all the places of this list (the subcategory toggle while its own colour, written only when set, is empty; the price boxes\' labels, for screen readers only, take none)', [$toggleOwn, array_values(array_filter($coloured, static fn (string $selector): bool => array_filter($mutedPlaces, static fn (array $patterns): bool => array_filter($patterns, static fn (string $pattern): bool => preg_match($pattern, $selector) === 1) !== []) === []))], [true, []]);
$check('[SV11] each place is drawn: by the module, or the count by the colour field type\'s chip', [$undrawn, str_contains($chipLayout, 'class="af-chip-more"')], [[], true]);
$moreRules = array_values(array_filter($sheets['mod_alfa_filters'], static fn (array $rule): bool => preg_match('/\.af-more$/', $rule['selector']) === 1));
$check(
    '[SV11] ★ a list\'s Show more link keeps the text\'s colour',
    array_values(array_filter(array_merge(...array_map(static fn (array $rule): array => $rule['declarations'], $moreRules)), static fn (array $declaration): bool => $declaration[0] === 'color')),
    [['color', 'var(--alfa-filters-text)']],
);
// The help says what the colour is for, never where it shows: no place of the list above in its words (the reset
// links aside, a kind of text and not a place), no word of where or when a text shows, no Show more link.
$check('[SV11] ★ the help names no place: none of the list above, no word of where or when a text shows, no Show more link', [
    $mutedWords !== '',
    array_values(array_filter(array_keys($mutedPlaces), static fn (string $words): bool => $words !== 'the reset links' && stripos($mutedWords, $words) !== false)),
    preg_match_all('/\b(beside|next to|under|above|below|inside|on top of|while|when it|when its|show[ -]more)\b/i', $mutedWords, $where) > 0 ? array_values(array_unique(array_map('strtolower', $where[1]))) : [],
], [true, [], []]);

// SV12
echo "SV12 one dark rule in two kinds: the palette for light only, a part's colour in both modes, empty the theme's\n";

/** The light colour settings of the module's palette; every other colour setting of a Style tab is a part's. */
$paletteSettings = ['style_surface', 'style_text', 'style_muted', 'style_hairline', 'style_accent', 'filter_text_color'];
/** The two selectors a dark value is keyed on, as the storefront palette's dark cut writes them. */
$darkKeys = [
    ':is(:root[data-theme="dark"],:root[data-theme-default="dark"]:not([data-theme]))',
    ':is(:root[data-theme="auto"],:root[data-theme-default="auto"]:not([data-theme]))',
];

/**
 * What a variable holds on a module's root, as the cascade picks it: among the rules whose subject is the root (the
 * stylesheet's, then the instance's light rule and its dark rules, as the dispatcher writes them when the settings
 * hold a colour), the heaviest, the later of two as heavy. A page is 'light' (no dark theme declared), 'dark' (the
 * dark theme declared) or 'auto' (the theme left to a device set to dark): each matches the rules keyed on its own
 * theme only. 'L' and 'D' are the colours chosen, light and dark; a stylesheet value is its text; null, nothing
 * declares it.
 */
$resolve = static function (array $rules, string $root, string $variable, bool $light, bool $dark, string $page) use ($darkKeys, $selectorsOf, $compoundsOf, $weightOf): ?string {
    $candidates = [];
    $order = 0;
    $all = $rules;

    if ($light) {
        $all[] = ['selector' => '.' . $root . '-7', 'declarations' => [[$variable, 'L']]];
    }

    if ($dark) {
        foreach ($darkKeys as $key) {
            $all[] = ['selector' => $key . ' .' . $root . '-7', 'declarations' => [[$variable, 'D']]];
        }
    }

    foreach ($all as $rule) {
        $order++;

        foreach ($rule['declarations'] as [$property, $value]) {
            if ($property !== $variable) {
                continue;
            }

            foreach ($selectorsOf($rule['selector']) as $selector) {
                $compounds = $compoundsOf($selector);
                $subject = (string) preg_replace('/^:where\((.*)\)$/', '$1', (string) array_pop($compounds));

                if (!\in_array($subject, ['.' . $root, '.' . $root . '-7'], true) || preg_match('/\.[\w-]/', implode(' ', $compounds)) === 1) {
                    continue;
                }

                if (str_contains($selector, 'data-theme') && !str_contains($selector, '[data-theme="' . $page . '"]')) {
                    continue;
                }

                $candidates[] = [$weightOf($selector), $order, $value];
            }
        }
    }

    if ($candidates === []) {
        return null;
    }

    usort($candidates, static fn (array $a, array $b): int => [$b[0], $b[1]] <=> [$a[0], $a[1]]);

    return $candidates[0][2];
};

/** The fallbacks a module's rules give a variable where they read it: var(--name, fallback). */
$fallbacksOf = static function (array $rules, string $variable): array {
    $found = [];

    foreach ($rules as $rule) {
        foreach ($rule['declarations'] as [, $value]) {
            $at = 0;

            while (($at = strpos($value, 'var(' . $variable, $at)) !== false) {
                $rest = substr($value, $at + 4 + \strlen($variable));

                if (preg_match('/^[\w-]/', $rest) === 1) {
                    $at++;

                    continue;
                }

                $depth = 1;
                $inside = '';

                foreach (str_split($rest) as $char) {
                    $depth += $char === '(' ? 1 : ($char === ')' ? -1 : 0);

                    if ($depth === 0) {
                        break;
                    }

                    $inside .= $char;
                }

                $found[] = trim(ltrim(trim($inside), ','));
                $at++;
            }
        }
    }

    return $found;
};

/** A value that is the theme's: a token of the storefront (or, for Easy Articles, of the site), or the page's text. */
$themes = static fn (?string $value): bool => $value !== null && preg_match('/^var\(--(?:alfa|easy)-|^currentColor$|^var\(--mod-[\w-]+-(?:accent|surface|muted|hairline)\b|^var\(--alfa-[\w-]+\)/', $value) === 1;

$kinds = [];
$wrongKind = [];
$emptyNotTheme = [];

foreach ($styleForms as $id => $form) {
    $module = $form['module'];
    $root = ROOTS[$module];
    $rules = $sheets[$module];

    foreach ($form['fields'] as $name => $variables) {
        if (str_ends_with($name, '_dark') || !isset($form['fields'][$name . '_dark'])) {
            continue;
        }

        $kind = \in_array($name, $paletteSettings, true) ? 'palette' : 'part';
        $kinds[$kind][] = $id . ' ' . $name;

        foreach ($variables as $variable) {
            $got = [];

            foreach (['empty' => [false, false], 'light only' => [true, false], 'dark only' => [false, true], 'both' => [true, true]] as $case => [$light, $dark]) {
                $got[$case] = [
                    'light' => $resolve($rules, $root, $variable, $light, $dark, 'light'),
                    'dark' => $resolve($rules, $root, $variable, $light, $dark, 'dark'),
                    'auto' => $resolve($rules, $root, $variable, $light, $dark, 'auto'),
                ];
            }

            // The palette: a light colour stays on the light page, the dark page takes the stylesheet's dark value
            // (the theme's) or the dark colour chosen. A part: a light colour serves both, a dark one wins in dark.
            $want = $kind === 'palette'
                ? ['light only' => ['L', 'theme'], 'dark only' => ['theme', 'D'], 'both' => ['L', 'D']]
                : ['light only' => ['L', 'L'], 'dark only' => ['unchosen', 'D'], 'both' => ['L', 'D']];

            foreach ($want as $case => [$onLight, $onDark]) {
                foreach (['light' => $onLight, 'dark' => $onDark, 'auto' => $onDark] as $page => $expected) {
                    $value = $got[$case][$page];
                    $ok = match ($expected) {
                        'L', 'D' => $value === $expected,
                        'theme' => $value !== 'L' && $value !== 'D' && $themes($value),
                        'unchosen' => $value !== 'L' && $value !== 'D',
                    };

                    if (!$ok) {
                        $wrongKind[] = $id . ' ' . $name . ' ' . $variable . ' ' . $case . ' on a ' . $page . ' page: ' . var_export($value, true);
                    }
                }
            }

            // Empty: the theme's in both modes. The palette's from the stylesheet on the root (its dark value keyed on
            // the page's theme); a part's from the fallback every rule that reads it gives, the stylesheet having no
            // dark value of its own for it.
            if ($kind === 'palette') {
                if (!$themes($got['empty']['light']) || !$themes($got['empty']['dark']) || $got['empty']['light'] === $got['empty']['dark'] || $got['empty']['auto'] !== $got['empty']['dark']) {
                    $emptyNotTheme[] = $id . ' ' . $name . ' ' . $variable . ': ' . json_encode($got['empty']);
                }

                continue;
            }

            $fallbacks = $got['empty']['light'] === null ? $fallbacksOf($rules, $variable) : [$got['empty']['light']];
            $bad = array_values(array_filter($fallbacks, static fn (string $fallback): bool => !$themes($fallback)));

            if ($fallbacks === [] || $bad !== [] || $got['empty']['dark'] !== $got['empty']['light'] || $got['empty']['auto'] !== $got['empty']['light']) {
                $emptyNotTheme[] = $id . ' ' . $name . ' ' . $variable . ': ' . json_encode([$fallbacks, $got['empty']]);
            }
        }
    }
}

$judged = [['selector' => ':where(.r)', 'declarations' => [['--x', 'base']]], ['selector' => ':is(:root[data-theme="dark"]) .r', 'declarations' => [['--x', 'dark']]]];
$check('[SV12] the judge reads the cascade: a heavier rule wins, the later of two as heavy, a dark rule only on a page of its own theme', [
    $resolve($judged, 'r', '--x', true, false, 'dark'),
    $resolve($judged, 'r', '--x', true, false, 'auto'),
    $resolve([['selector' => ':where(.r)', 'declarations' => [['--x', 'base']]]], 'r', '--x', true, false, 'light'),
    $resolve([['selector' => ':where(.r) .s', 'declarations' => [['--x', 'below']]]], 'r', '--x', false, false, 'light'),
    $themes('var(--alfa-hairline, #374151)'), $themes('#007bff'), $themes(null),
], ['dark', 'L', 'L', null, true, false, false]);
$check('[SV12] the two kinds are read: the palette\'s and the parts\' colour settings with a dark twin, in the five modules', [\count($kinds['palette'] ?? []), \count($kinds['part'] ?? [])], [22, 15]);
$check('[SV12] ★ each colour, chosen for light only, for dark only and for both: the palette\'s light colour stays on the light page, a part\'s serves both; a dark colour wins on the dark page and never reaches the light one', $wrongKind, []);
$counterRules = array_values(array_filter($sheets['mod_alfa_cart'], static fn (array $rule): bool => str_ends_with($rule['selector'], '.cart-toggler::after')));
$check('[SV12] ★ the cart\'s counter: its badge the setting, else the storefront\'s main buttons, its number their text colour', array_values(array_filter(
    array_merge(...array_map(static fn (array $rule): array => $rule['declarations'], $counterRules)),
    static fn (array $declaration): bool => \in_array($declaration[0], ['background-color', 'color'], true),
)), [['background-color', 'var(--mod-alfa-cart-counter-color, var(--alfa-action-primary-bg, #333))'], ['color', 'var(--alfa-action-primary-color, #fff)']]);
$check('[SV12] ★ each colour left empty is the theme\'s in both modes: the palette\'s from the stylesheet\'s light and dark values, a part\'s from the fallback of every rule that reads it, the cart\'s counter too', $emptyNotTheme, []);

// The reason of each kind, once, in each module's Style note; the parts' only where the module has parts.
$notes = [];

foreach ($styleForms as $id => $form) {
    $module = $form['module'];
    $strings = parse_ini_file($moduleFile($module, 'language/en-GB/' . $module . '.ini'), false, INI_SCANNER_RAW) ?: [];
    [$note] = $element($form, 'style_note');
    $words = (string) ($strings[(string) ($note['description'] ?? '')] ?? '');
    $hasParts = array_filter(array_keys($form['fields']), static fn (string $name): bool => !str_ends_with($name, '_dark') && isset($form['fields'][$name . '_dark']) && !\in_array($name, $paletteSettings, true)) !== [];
    $notes[$id] = [
        'palette' => str_contains($words, 'apply to light mode only') || str_contains($words, 'A colour applies to light mode only'),
        'reason' => str_contains($words, 'turns dark with the page') && str_contains($words, 'hard to read'),
        'parts' => str_contains($words, 'apply to both modes, since each part has a colour of its own') === $hasParts,
    ];
}

$check('[SV12] ★ each module\'s Style note says the palette is for light mode only and why, and the parts\' rule and why where it has parts', $notes, array_fill_keys(array_keys($styleForms), ['palette' => true, 'reason' => true, 'parts' => true]));

// SV13
echo "SV13 a page that declares no theme keeps every module light, as the storefront palette and the template\n";
$undeclared = [];
$keyed = [];

foreach (array_keys(ROOTS) as $module) {
    $dispatcherCode = (string) file_get_contents($moduleFile($module, 'src/Dispatcher/Dispatcher.php'));
    $sheetCode = '';

    foreach (glob($moduleFile($module, 'media/css') . '/*.css') ?: [] as $file) {
        $sheetCode .= (string) file_get_contents($file);
    }

    if (preg_match('/:not\(\[data-theme\]\):not\(\[data-theme-default\]\)/', $dispatcherCode . $sheetCode) === 1) {
        $undeclared[] = $module;
    }

    // Each dark rule of the stylesheet is keyed on one of the palette's two selectors; the dispatcher writes both.
    foreach ($sheets[$module] as $rule) {
        if (str_contains($rule['selector'], 'data-theme')) {
            $key = (string) preg_replace('/\s+/', '', (string) preg_replace('/\)\s.*$/s', ')', $rule['selector']));

            if (!\in_array($key, $darkKeys, true)) {
                $keyed[] = $module . ' ' . $rule['selector'];
            }
        }
    }

    foreach ($darkKeys as $key) {
        if (!str_contains($dispatcherCode, "'" . $key . " '")) {
            $keyed[] = $module . ' dispatcher ' . $key;
        }
    }
}

$tokens = (string) preg_replace('/\s+/', '', (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($shopMedia . '/css/site/tokens.css')));
$check('[SV13] the storefront palette\'s dark cut is keyed on those two selectors and on nothing that answers the device alone', [str_contains($tokens, $darkKeys[0] . '{'), str_contains($tokens, '@media(prefers-color-scheme:dark){' . $darkKeys[1] . '{'), preg_match('/:not\(\[data-theme\]\):not\(\[data-theme-default\]\)/', $tokens)], [true, true, 0]);
$check('[SV13] ★ no module\'s stylesheet or dispatcher turns dark on a page that declares no theme (cart, filters, catalogue, search, Easy Articles)', $undeclared, []);
$check('[SV13] ★ every dark rule of a module is keyed on the palette\'s two selectors, the stylesheet\'s and the dispatcher\'s alike', $keyed, []);

// SV14
echo "SV14 no colour setting stores a colour by default, and an empty filters colour takes its role's colour\n";
$stored = [];
$asked = [];

foreach ($styleForms as $id => $form) {
    $module = $form['module'];
    $dispatcherCode = (string) file_get_contents($moduleFile($module, 'src/Dispatcher/Dispatcher.php'));

    foreach (simplexml_load_file($moduleFile($module, $module . '.xml'))->xpath('//field[@type="color"]') as $colour) {
        if ((string) $colour['default'] !== '') {
            $stored[] = $id . ' ' . $colour['name'] . ' ' . $colour['default'];
        }

        if (preg_match("/->get\\(\\s*'" . preg_quote((string) $colour['name'], '/') . "'\\s*,\\s*'([^']+)'/", $dispatcherCode, $default) === 1) {
            $asked[] = $id . ' ' . $colour['name'] . ' ' . $default[1];
        }
    }
}

$check('[SV14] ★ every colour setting of the five modules stores nothing by default, so an emptied box stays empty', $stored, []);
$check('[SV14] ★ and no dispatcher asks for one with a colour of its own as the default', $asked, []);

// Each filters part's role, the colour its rules fall back on.
$roles = [
    '--mod-alfa-filters-checkbox-color' => ['var(--alfa-filters-accent)'],
    '--mod-alfa-filters-checkbox-color-before' => ['var(--alfa-filters-border)'],
    '--mod-alfa-filters-checkbox-color-disabled' => ['var(--alfa-filters-border)', 'var(--alfa-filters-surface-hover)'],
    '--mod-alfa-filters-submit-color' => ['var(--alfa-filters-accent)'],
    '--mod-alfa-filters-submit-color-hover' => ['var(--alfa-filters-accent-hover)'],
    '--mod-alfa-filters-submit-color-text' => ['var(--alfa-action-primary-color, var(--alfa-filters-surface))'],
    '--mod-alfa-filters-toggler-color' => ['var(--alfa-filters-accent)'],
    '--mod-alfa-filters-subcategory-toggle-color' => ['var(--alfa-filters-text-secondary)'],
    '--alfa-filters-toggle-color-hover' => ['var(--alfa-filters-text)'],
    '--mod-alfa-filters-filter-text-color-hover' => ['var(--alfa-filters-accent)'],
    '--alfa-filters-track-active-color' => ['var(--alfa-filters-accent)'],
];
$roleGot = [];

foreach ($roles as $variable => $want) {
    $roleGot[$variable] = array_values(array_unique($fallbacksOf($sheets['mod_alfa_filters'], $variable)));
    sort($roleGot[$variable]);
    sort($roles[$variable]);
}

$check('[SV14] ★ each filters part, empty, takes its role\'s colour: the main buttons\' (and under the pointer), their text, the panel\'s lines, secondary text and text, in every rule that reads it', $roleGot, $roles);
$filtersFlat = (string) preg_replace('/\s+/', ' ', (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($moduleFile('mod_alfa_filters', 'media/css/filters.css'))));
$onFill = 'var(--mod-alfa-filters-submit-color-text, var(--alfa-action-primary-color, var(--alfa-filters-surface)))';
$check('[SV14] ★ on a filled part the text and the mark pair with the fill: the tick and the radio dot, a chosen option, the results button\'s text, and the filters button\'s text as the main buttons\' text', [
    substr_count($filtersFlat, 'box-shadow: inset 1em 1em ' . $onFill . ';'),
    (bool) preg_match('/\.af-chip-input:checked \+ \.af-chip \{[^}]*color: ' . preg_quote($onFill, '/') . ';/', $filtersFlat),
    (bool) preg_match('/\.af-show-results \{[^}]*color: ' . preg_quote($onFill, '/') . ';/', $filtersFlat),
    (bool) preg_match('/\.filters-offcanvas-toggler \{[^}]*color: var\(--alfa-action-primary-color, var\(--alfa-filters-surface\)\);/', $filtersFlat),
    preg_match('/inset 1em 1em #fff/', $filtersFlat),
], [2, true, true, true, 0]);

// SV15
echo "SV15 the catalogue card's border: the module's own, in its Lines and borders\n";
$catalogFlat = (string) preg_replace('/\s+/', ' ', (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($moduleFile('mod_alfa_catalog', 'media/css/catalog.css'))));
$cardRule = preg_match('/:where\(\.mod-alfa-catalog\) \.item-card \{([^}]*)\}/', $catalogFlat, $card) === 1 ? $card[1] : '';
$cardDrawers = [];

foreach ([$siteLayouts, $siteTmpl, $pluginsDir, $moduleFile('mod_alfa_catalog', 'tmpl')] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), '.php') && preg_match('/class="item-card[" ]/', (string) file_get_contents($file->getPathname())) === 1) {
            $cardDrawers[] = str_replace([$component . '/', $docroot . '/'], '', $file->getPathname());
        }
    }
}

sort($cardDrawers);
$named = [];

foreach (['administrator', 'site', 'media', 'modules', 'plugins', 'api'] as $folder) {
    $path = $installed ? null : $component . '/' . $folder;

    if ($path === null || !is_dir($path)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/\.(php|css|js|xml|ini)$/', $file->getFilename()) === 1 && str_contains((string) file_get_contents($file->getPathname()), '--mod-alfa-catalog-card-border-color')) {
            $named[] = $file->getFilename();
        }
    }
}

$check('[SV15] the card is drawn by the module\'s own templates only, no layout of the component', array_map('basename', $cardDrawers), $installed ? array_map('basename', $cardDrawers) : ['default_card_category.php', 'default_card_manufacturer.php', 'default_card_product.php']);
$check('[SV15] ★ its border is drawn in the catalogue\'s Lines and borders, and its rule holds no colour of its own', [
    str_contains($cardRule, 'border: 1px solid var(--mod-alfa-catalog-hairline);'),
    preg_match('/#[0-9a-f]{3,8}\b|\b(?:black|white)\b|rgba?\(/i', $cardRule),
], [true, 0]);
$check('[SV15] ★ the variable nothing wrote is gone, with its black fallback: no shipped file names it', $named, []);

// SV16
echo "SV16 the cart: a line's options as the shop draws them, its own colours in its panel, one radius, a scroll lock that holds\n";
$cartFlat = (string) preg_replace('/\s+/', ' ', (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($moduleFile('mod_alfa_cart', 'media/css/cart.css'))));
$shopCart = (string) preg_replace('/\s+/', ' ', (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($shopMedia . '/css/site/cart.css')));
$fieldSheet = (string) file_get_contents($shopMedia . '/css/site/cart-field.css');
$fieldFlat = (string) preg_replace('/\s+/', ' ', (string) preg_replace('~/\*.*?\*/~s', '', $fieldSheet));
$assets = json_decode((string) file_get_contents($shopMedia . '/joomla.asset.json'), true)['assets'] ?? [];
$fieldAsset = array_values(array_filter($assets, static fn (array $asset): bool => ($asset['name'] ?? '') === 'com_alfa.cart-field' && ($asset['type'] ?? '') === 'style'))[0] ?? [];
$fieldLayout = (string) file_get_contents($siteLayouts . '/cart/field.php');
$cartDispatcher = (string) file_get_contents($moduleFile('mod_alfa_cart', 'src/Dispatcher/Dispatcher.php'));
$cartTotals = (string) file_get_contents($moduleFile('mod_alfa_cart', 'tmpl/default_totals.php'));
$fieldClasses = ['.cart-item-fields', '.cart-item-field-label', '.cart-item-field-value'];
$check('[SV16] ★ a line\'s chosen options look as the shop draws them, from one stylesheet: its own asset, loaded by the cart.field layout and by the module (whose lines can arrive after an add); the cart page\'s and the module\'s stylesheets give them no look of their own', [
    array_map(static fn (string $class): bool => str_contains($fieldFlat, ':where(.alfa-app) ' . $class . ' {'), $fieldClasses),
    array_map(static fn (string $class): bool => preg_match('/' . preg_quote($class, '/') . ' \{(?:\s*--[\w-]+:[^;]*;)*\s*[a-z]/', $shopCart . $cartFlat) === 1, $fieldClasses),
    [$fieldAsset['uri'] ?? null, $fieldAsset['dependencies'] ?? null],
    str_contains($fieldLayout, "->useStyle('com_alfa.cart-field')"),
    str_contains($cartDispatcher, "->useStyle('com_alfa.cart-field')"),
], [[true, true, true], [false, false, false], ['com_alfa/site/cart-field.min.css', ['com_alfa.tokens']], true, true]);
$check('[SV16] ★ in the cart the options\' label and value take the cart\'s Text and Secondary text, as do the shipping line\'s words before a method is chosen', [
    str_contains($fieldFlat, '.cart-item-field-value { color: var(--alfa-muted-color); }'),
    str_contains($cartFlat, ':where(.mod-alfa-cart) .cart-item-fields { --alfa-surface-color: var(--alfa-cart-surface-color); --alfa-muted-color: var(--alfa-cart-muted); }'),
    str_contains($cartFlat, ':where(.mod-alfa-cart) .cart-shipping-later { color: var(--alfa-cart-muted); }'),
    (bool) preg_match("/<span class=\"cart-shipping-later\"><\\?php echo Text::_\\('COM_ALFA_CART_SUMMARY_SHIPPING_LATER'\\); \\?><\\/span>/", $cartTotals),
], [true, true, true, true]);
$check('[SV16] ★ the stepper takes the cart\'s Lines and borders and Corner radius, which are the storefront\'s while empty', [
    str_contains($cartFlat, ':where(.mod-alfa-cart) .stepper { --alfa-hairline: var(--alfa-cart-hairline); --alfa-radius: var(--alfa-cart-radius); }'),
    str_contains($cartFlat, '--alfa-cart-hairline: var(--alfa-hairline, '),
    str_contains($cartFlat, '--alfa-cart-radius: var(--alfa-radius, '),
], [true, true, true]);
$radiusUses = [];

foreach (['.cart-checkout' => '--alfa-cart-radius', '.close-btn' => '--alfa-cart-radius-sm'] as $selector => $variable) {
    $radiusUses[$selector] = (bool) preg_match('/:where\(\.mod-alfa-cart\) ' . preg_quote($selector, '/') . ' \{[^}]*border-radius: var\(' . $variable . '\);/', $cartFlat);
}

$check('[SV16] ★ one Corner radius for the whole cart: written to the buttons\' and the panel\'s radius, the panel reads its own in every opening, the close button three quarters, the counter stays a pill', [
    str_contains($cartDispatcher, "'--alfa-cart-radius:' . \$radius . ';--alfa-cart-radius-panel:' . \$radius . ';'"),
    $radiusUses,
    array_map(static fn (string $opening): bool => preg_match('/:where\(\.mod-alfa-cart\)\.' . $opening . ' \.mod-alfa-cart-data-inner \{[^}]*border-radius: [^;]*var\(--alfa-cart-radius-panel\)/', $cartFlat) === 1, ['zoomIn', 'fromTop', 'fromLeft', 'fromRight']),
    str_contains($cartFlat, '--alfa-cart-radius-sm: calc(var(--alfa-cart-radius) * 0.75);'),
    str_contains($cartFlat, '--alfa-cart-radius-panel: var(--alfa-radius-panel, '),
    (bool) preg_match('/\.cart-toggler::after \{[^}]*border-radius: 9px;/', $cartFlat),
], [true, ['.cart-checkout' => true, '.close-btn' => true], [true, true, true, true], true, true, true]);

// Every class a module's script puts on the page's root or body has a rule whose subject is that element.
$pageClasses = [];

foreach (array_keys(ROOTS) as $module) {
    foreach (glob($moduleFile($module, 'media/js') . '/*.js') ?: [] as $script) {
        if (str_contains(basename($script), '.min.')) {
            continue;
        }

        $code = (string) file_get_contents($script);
        preg_match_all('/(?:document\.querySelector\(\s*["\']html["\']\s*\)|document\.documentElement|htmlElement)\.classList\.(?:add|toggle)\(\s*["\']([\w-]+)["\']/', $code, $added);

        foreach (array_unique($added[1]) as $class) {
            $ruled = false;

            foreach ($sheets[$module] ?? $rulesOf($module) as $rule) {
                foreach ($selectorsOf($rule['selector']) as $selector) {
                    $compounds = $compoundsOf($selector);

                    if (\count($compounds) === 1 && preg_match('/^(?:html|:root)?\.' . preg_quote($class, '/') . '$/', $compounds[0]) === 1) {
                        $ruled = true;
                    }
                }
            }

            $pageClasses[$module . ' ' . $class] = $ruled;
        }
    }
}

$check('[SV16] ★ the class a script puts on the page\'s root has a rule for that element, not one inside the module: the cart\'s scroll lock, as the filters\' (no other module puts one there)', $pageClasses, ['mod_alfa_cart mod-alfa-cart-no-scroll' => true, 'mod_alfa_filters filters-noscroll' => true]);
$check('[SV16] the lock is the page\'s overflow, and the class is put on <html> when the cart opens and taken off when it closes', [
    str_contains($cartFlat, 'html.mod-alfa-cart-no-scroll { overflow: hidden; }'),
    substr_count((string) file_get_contents($moduleFile('mod_alfa_cart', 'media/js/cart.js')), 'document.querySelector("html").classList.remove("mod-alfa-cart-no-scroll")'),
], [true, 2]);

// SV17
echo "SV17 the component names no module in what it shares with them\n";
$shared = [];

foreach (['media/css/site/tokens.css', 'media/css/site/stepper.css', 'media/css/site/cart.css', 'media/css/site/cart-field.css', 'site/layouts/cart/field.php'] as $relative) {
    $path = $installed
        ? (str_starts_with($relative, 'media/') ? $docroot . '/media/com_alfa/' . substr($relative, 6) : $docroot . '/components/com_alfa/' . substr($relative, 5))
        : $component . '/' . $relative;
    $shared[$relative] = preg_match(MODULE_NAME, (string) file_get_contents($path));
}

$check('[SV17] ★ the storefront palette, the stepper, the cart page\'s look and the shared look of a line\'s options name no module', $shared, array_fill_keys(array_keys($shared), 0));

echo "\nstyle variables: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
