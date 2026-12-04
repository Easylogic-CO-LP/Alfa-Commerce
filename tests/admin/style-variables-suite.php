<?php

/**
 * A STYLE SETTING SAYS IN PLAIN WORDS WHAT IT DOES; THE CSS VARIABLE IT STANDS FOR SHOWS APART, ON A LINE OF ITS OWN.
 *
 * The owner's ruling of 4 Dec: the help of a colour or style setting is written for a plain user, and the CSS variable
 * behind it stays there for a developer. The description says what the setting does and what an empty value gives;
 * under it, on a line of its own in small type, "CSS: --name", the name as code. The name lives in the field's XML
 * (cssvariables="--name"), never in a language string, so no translation can touch it. One way in every module: the
 * Style tabs of the five, all drawn by the component's style field types (Stylecolor, Stylenumber) and its one line
 * layout (form.cssvariables), which the modules' card look editors draw too. A shop worker's form shows no CSS at all
 * (the owner's ruling for labels): a label's and a discount badge's colours say in plain words what an empty value
 * gives, and Joomla draws them as its own colour field.
 *
 *   [SV1] ★ no language string of the package names a CSS variable: every en-GB file it ships (the component's, the
 *         five modules', the plugins'), no "--name" in any string.
 *   [SV2] ★ each style setting names its variables in its XML, the ones in this suite's table, as a style type of the
 *         component; no other field of those forms is one.
 *   [SV3] ★ each setting's row in its admin form is Joomla's own row, the description in plain words, then the
 *         variables on a line of their own: <small class="form-text">CSS: <code>--name</code></small>, with the
 *         description's classes, after it; a name that is no CSS variable's is not shown, a field that names none
 *         draws as Joomla draws it, and the line's words are code.
 *   [SV4] ★ each setting's variable is the one its CSS reads: the module's stylesheet, or the rule its dispatcher
 *         writes, reads var(--name), and the dispatcher writes that variable from that setting (a dark twin through
 *         the same list).
 *   [SV5] ★ every setting of a Style tab that its dispatcher writes to a variable the CSS reads shows the line, so a
 *         new one cannot miss it; a setting whose variable nothing reads shows none, and is named here.
 *   [SV6] the card look editors of the catalogue and the articles draw their settings' variables through the same
 *         line, after the description and not inside it; their old "CSS variables:" words are gone.
 *   [SV7] ★ the component's own forms show no CSS line anywhere: none of its forms names a CSS variable or uses a
 *         style type, its label and discount badge colours draw as Joomla's own colour field, and none of its
 *         screens or layouts draws the line.
 *
 * Joomla's administrator application, with no database: the forms load from this copy's files and each field is
 * drawn as the module's and the component's edit screens draw it.
 *
 *   php tests/admin/style-variables-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/style-variables-suite.php
 *
 * In repository mode the docroot's administrator/components/com_alfa must be this copy (a link to its administrator
 * folder), since Joomla reads the component's layouts from there.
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
    ]) + ['style_radius' => ['--alfa-cart-radius']]],
    'mod_alfa_search' => ['module' => 'mod_alfa_search', 'fieldset' => 'style', 'fields' => with_dark([
        'style_surface' => ['--alfa-search-surface'],
        'style_text' => ['--alfa-search-surface-color'],
        'style_muted' => ['--alfa-search-muted'],
        'style_hairline' => ['--alfa-search-hairline'],
    ]) + ['style_radius' => ['--alfa-search-radius']]],
    'mod_alfa_filters' => ['module' => 'mod_alfa_filters', 'fieldset' => 'styling', 'fields' => with_dark([
        'style_surface' => ['--alfa-filters-surface'],
        'style_muted' => ['--alfa-filters-text-secondary'],
        'style_hairline' => ['--alfa-filters-border'],
        'checkbox_color' => ['--mod-alfa-filters-checkbox-color'],
        'checkbox_color_before' => ['--mod-alfa-filters-checkbox-color-before'],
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

/** The colour fields of the component's own forms: a shop worker's, drawn as Joomla's colour field, no CSS at all. */
const COMPONENT_COLOURS = ['label.xml' => ['bg', 'color'], 'label_look.xml' => ['bg', 'color'], 'item_own_label.xml' => ['bg', 'color'], 'discount.xml' => ['tag_bg', 'tag_color']];

/** Settings of a Style tab that their dispatcher writes to a variable no CSS reads: drawn without the line. */
const UNREAD = ['mod_alfa_filters checkbox_color_disabled --mod-alfa-filters-checkbox-color-disabled'];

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
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Field\StylecolorField;
use Alfa\Component\Alfa\Administrator\Field\StylenumberField;
use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;
use Joomla\CMS\Component\ComponentHelper;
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
    if (isset($form['module'])) {
        $own($moduleFile($form['module'], 'language/en-GB/' . $form['module'] . '.ini'));
    }
}

$app->loadDocument();
// The administrator's layouts ask the application for its template, which Joomla reads from the database: an installed
// one is pinned, as the suites that draw the administrator's layouts do.
(new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
    ->setValue($app, (object) ['template' => 'atum', 'params' => new \Joomla\Registry\Registry(), 'parent' => '', 'inheritable' => 0]);
$app->set('themeInherits', '');
// com_alfa installed and on, as Joomla reads it from the database (the stand-in holds no row): Joomla draws a
// component's layouts only for one it finds enabled.
(new ReflectionProperty(ComponentHelper::class, 'components'))
    ->setValue(null, ['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);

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
 * in; Joomla's inline help on, as both screens have it (the "Toggle Inline Help" button), unless asked otherwise.
 */
$loadForm = static function (array $form, bool $inlineHelp = true) use ($formFile): Form {
    static $count = 0;
    $loaded = new Form('style-variables-' . ++$count, ['control' => 'jform']);
    $loaded->load($inlineHelp ? '<form><config><inlinehelp button="show"/></config></form>' : '<form/>');
    $loaded->loadFile($formFile($form), false, isset($form['module']) ? '//config' : false);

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
        array_column(array_filter($styleForms, static fn (array $form): bool => isset($form['module'])), 'module'),
    ))),
    \count(array_filter(array_keys($languageFiles), static fn (string $path): bool => str_starts_with($path, 'plugins/'))) > 5,
], [true, [], true]);
$check('[SV1] ★ no string of them names a CSS variable (' . \count($languageFiles) . ' files)', $named, []);

// SV2
echo "SV2 each style setting names its variables in its XML\n";
$attributes = [];
$types = [];

foreach ($styleForms as $id => $form) {
    foreach ($form['fields'] as $name => $variables) {
        [$field] = $element($form, $name);
        $attributes[$id . ' ' . $name] = $field === null ? null : array_map('trim', explode(',', (string) $field['cssvariables']));
        $types[$id . ' ' . $name] = $field === null ? null : (string) $field['type'];
    }
}

$want = [];

foreach ($styleForms as $id => $form) {
    foreach ($form['fields'] as $name => $variables) {
        $want[$id . ' ' . $name] = $variables;
    }
}

$check('[SV2] ★ each setting\'s XML names the variables it stands for (' . \count($want) . ' settings)', $attributes, $want);
$check('[SV2] each is a style type of the component: a colour or a number', array_values(array_unique($types)), ['Stylecolor', 'Stylenumber']);
$others = [];

foreach ($styleForms as $id => $form) {
    $xml = simplexml_load_file($formFile($form));

    foreach ($xml->xpath('//field[@cssvariables or @type="Stylecolor" or @type="Stylenumber"]') as $field) {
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
$check('[SV3] the forms reach the component\'s style types through their field prefix', array_keys($classes), [StylecolorField::class, StylenumberField::class]);
$check('[SV3] each description is drawn, and in plain words: no variable in it', [
    array_keys(array_filter($descriptions, static fn (?string $text): bool => $text === null || $text === '')),
    array_keys(array_filter($descriptions, static fn (?string $text): bool => preg_match(VARIABLE_IN_TEXT, (string) $text) === 1)),
], [[], []]);
$check('[SV3] with the inline help on, the line hides and shows with the description (Joomla\'s classes)', $read($loadForm($styleForms['mod_alfa_catalog'])->getField('style_accent', 'params')->renderField())['lineClass'], 'hide-aware-inline-help d-none');
$check('[SV3] without it, the line shows as the description does, with no class', $read($loadForm($styleForms['mod_alfa_cart'], false)->getField('style_radius', 'params')->renderField())['lineClass'], '');

/** The same field as Joomla's own type and as the component's style type: their rows, the variables' line taken out. */
$pair = static function (string $joomlaType, string $styleType, string $variables) use ($read): array {
    $rows = [];

    foreach ([$joomlaType => '', $styleType => ' cssvariables="' . $variables . '"'] as $type => $attribute) {
        $form = new Form('style-variables-pair-' . $type, ['control' => 'jform']);
        $form->load('<form><config><inlinehelp button="show"/></config><fieldset name="style" addfieldprefix="Alfa\\Component\\Alfa\\Administrator\\Field">'
            . '<field name="look" type="' . $type . '" label="COM_ALFA_FORM_LBL_LABEL_BG" description="COM_ALFA_FORM_DESC_LABEL_BG"' . $attribute . ' showon="other:1"/>'
            . '<field name="other" type="text"/></fieldset></form>');
        $rows[$type] = $form->getField('look')->renderField();
    }

    return $rows;
};
$colours = $pair('color', 'Stylecolor', '--alfa-label-bg');
$numbers = $pair('number', 'Stylenumber', '--alfa-cart-radius');
$withoutLine = static fn (string $html): string => (string) preg_replace('~\s*<div class="hide-aware-inline-help d-none">\s*<small class="form-text">CSS: .*?</small>\s*</div>~s', '', $html);
$squash = static fn (string $html): string => trim((string) preg_replace('/>\s+</', '><', preg_replace('/\s+/', ' ', $html)));
$check('[SV3] ★ the row is Joomla\'s own, markup and classes, a showon included: only the line is added (a colour and a number)', [
    $squash($withoutLine($colours['Stylecolor'])) === $squash($colours['color']),
    $squash($withoutLine($numbers['Stylenumber'])) === $squash($numbers['number']),
    $colours['Stylecolor'] !== $colours['color'],
], [true, true, true]);

$plainForm = new Form('style-variables-plain', ['control' => 'jform']);
$plainForm->load('<form><fieldset name="style" addfieldprefix="Alfa\\Component\\Alfa\\Administrator\\Field">'
    . '<field name="plain" type="Stylecolor" description="COM_ALFA_FORM_DESC_LABEL_BG"/>'
    . '<field name="joomla" type="color" description="COM_ALFA_FORM_DESC_LABEL_BG"/>'
    . '<field name="odd" type="Stylecolor" description="COM_ALFA_FORM_DESC_LABEL_BG" cssvariables=" --good-name ,--Bad,color:red,--a--b,--x;},--, --two-2"/>'
    . '</fieldset></form>');
$check('[SV3] a style field that names no variable draws as Joomla\'s own field', [
    str_contains($plainForm->getField('plain')->renderField(), 'CSS:'),
    $squash(str_replace(['jform_plain', 'jform[plain]'], ['jform_joomla', 'jform[joomla]'], $plainForm->getField('plain')->renderField())) === $squash($plainForm->getField('joomla')->renderField()),
], [false, true]);
$check('[SV3] a name that is no CSS variable\'s is not shown: two hyphens, then lower case letters, digits and single hyphens', $read($plainForm->getField('odd')->renderField())['codes'], ['--good-name', '--two-2']);

$lineLayout = (string) file_get_contents($adminLayouts . '/form/cssvariables.php');
$rowLayout = (string) file_get_contents($adminLayouts . '/form/stylefield.php');
$check('[SV3] the line\'s words are code: no language string in its layout, "CSS:" written there once', [
    preg_match('/Text::|Language|->_\(/', $lineLayout),
    substr_count($lineLayout, '<small class="form-text">CSS: '),
    preg_match('/Text::|->_\(/', $rowLayout),
], [0, 1, 0]);
$check('[SV3] the layout escapes the names it is given and draws nothing for none', [
    (new FileLayout('form.cssvariables', null, ['component' => 'com_alfa', 'client' => 1]))->render(['variables' => ['--a', '<b>'], 'class' => '']),
    (new FileLayout('form.cssvariables', null, ['component' => 'com_alfa', 'client' => 1]))->render(['variables' => [], 'class' => 'x']),
], ["<div>\n    <small class=\"form-text\">CSS: <code>--a</code>, <code>&lt;b&gt;</code></small>\n</div>\n", '']);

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
        preg_match_all('/(--[a-z0-9-]+)\s*:\s*\{\$' . $local . '\}|\'(--[a-z0-9-]+)\'\s*=>\s*\$' . $local . '\b|\'(--[a-z0-9-]+):\'\s*\.\s*\$' . $local . '\b/', $source, $uses, PREG_SET_ORDER);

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
    if (!isset($form['module'])) {
        continue;
    }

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
    if (!isset($form['module'])) {
        continue;
    }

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
$check('[SV5] the settings written to a variable nothing reads show no line (the filters\' disabled checkbox colour: reported, its CSS reads other variables)', array_values(array_unique(array_filter($unread, static fn (string $item): bool => !str_ends_with(explode(' ', $item)[1], '_dark')))), UNREAD);

// SV6
echo "SV6 the card look editors draw the same line\n";
$editors = [];

foreach (['mod_alfa_catalog' => 'MOD_ALFA_CATALOG_LOOK_VARIABLES', 'mod_easy_articles' => 'MOD_EASY_ARTICLES_LOOK_VARIABLES'] as $module => $oldKey) {
    $layout = (string) file_get_contents($moduleFile($module, 'layouts/field/cardlook.php'));
    $description = preg_match('~<small class="form-text">\s*<\?php echo \$esc\(\$setting\[\'description\'\]\); \?>\s*</small>\s*</div>\s*(.{0,300})~s', $layout, $found) === 1 ? $found[1] : '';
    $editors[$module] = [
        'descriptionAlone' => $description !== '',
        'lineAfterIt' => (bool) preg_match("~^<\?php echo LayoutHelper::render\('form\.cssvariables', \['variables' => \\\$setting\['variables'\], 'class' => 'hide-aware-inline-help d-none'\], null, \['component' => 'com_alfa', 'client' => 1\]\); \?>~", $description),
        'oldWordsGone' => !str_contains($layout, $oldKey) && !\array_key_exists($oldKey, parse_ini_file($moduleFile($module, 'language/en-GB/' . $module . '.ini'), false, INI_SCANNER_RAW) ?: []),
    ];
}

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
        if (isset($field['cssvariables']) || \in_array(strtolower((string) $field['type']), ['stylecolor', 'stylenumber'], true)) {
            $styled[] = basename($file) . ' ' . $field['name'];
        }
    }
}

$check('[SV7] ★ no form of the component names a CSS variable or uses a style type (' . \count($formFiles) . ' forms)', $styled, []);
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
$ownLayouts = [realpath($adminLayouts . '/form/cssvariables.php'), realpath($adminLayouts . '/form/stylefield.php')];

foreach ([$adminTmpl, $adminLayouts, $siteTmpl, $siteLayouts] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php' || \in_array($file->getRealPath(), $ownLayouts, true)) {
            continue;
        }

        if (preg_match('/form\.cssvariables|form\.stylefield|CSS_VARIABLES_LAYOUT|STYLE_FIELD_LAYOUT/', (string) file_get_contents($file->getPathname())) === 1) {
            $drawing[] = substr($file->getPathname(), \strlen($component) + 1);
        }
    }
}

$check('[SV7] none of the component\'s screens or layouts draws the line (the two that are the line excepted)', $drawing, []);

echo "\nstyle variables: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
