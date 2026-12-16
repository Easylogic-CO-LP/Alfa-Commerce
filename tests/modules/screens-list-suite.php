<?php

/**
 * THE LIST OF SCREENS IN THE MODULES' ADVANCED TAB: ITS FORM, ITS SAVE AND THE CARD SETTINGS THAT FOLLOW IT.
 *
 * The Alfa Catalog and Easy Articles each hold a list of screens of their own: a name and the widths it covers, up to
 * one or from one. The card settings have a button for each. A row keeps what was set for it through its key, which the
 * form gives a new row and nobody sees. The two modules share no code; this suite asks the same of each.
 *
 *   [SL1] the field is in the Advanced tab of the module's own manifest: six rows at most, none at least.
 *   [SL2] what the form shows: the two default screens for a module that holds no list; its rows for one that does; no
 *         row for an emptied list, also when a refused save brings the form back as it was posted.
 *   [SL3] what a save keeps: a key for a row that came without one, the key of every other whatever its name, its width
 *         and its place; one key for one row; a name without markup, forty characters at most; six rows at most; an
 *         emptied list as no rows.
 *   [SL4] a row that cannot be used is refused with a sentence that names its place and the reason, every such row in
 *         one answer; the storefront reads the same list without it.
 *   [SL5] the module's dispatcher puts the rules of its own list on the page: the grids', the sliders' and the cards'.
 *   [SL6] in headless Chrome, with Joomla's own repeatable rows: the buttons of the module's card settings and of a
 *         tab's follow the list while it is edited (another name, another width, a row added, a row removed, a tab
 *         added); what is set for a row not saved yet is under its key in the value submitted, what was set for a
 *         removed one is not; the form so posted, saved by the module's own form, reads back on the storefront with
 *         each setting on its own screen.
 *   [SL7] in headless Chrome, two modules of different lists on one page: on each width each slider shows the cards, the
 *         arrows and the dots of its own module's screen.
 *   [SL8] the card settings, the module's and a tab's, get the level as CardLook reads what is stored: both parts
 *         always, four numbers where one was stored, a switch as 1 or 0, nothing of what is no setting.
 *
 * Joomla's forms, fields and layouts from the docroot, no shop and no database: nothing is read of one or written.
 *
 *   php tests/modules/screens-list-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/screens-list-suite.php
 *
 * In repository mode the docroot's modules must be this copy's (links to them, their media folders too), since Joomla
 * reads a module's forms and layouts from there.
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

/** What each module calls its own things. */
const MODULES = [
    'mod_alfa_catalog' => ['namespace' => 'Alfa\\Module\\AlfaCatalog\\Site', 'helper' => 'AlfaCatalogHelper', 'file' => 'catalog', 'root' => 'mod-alfa-catalog', 'slider' => 'catalogSlider', 'cards' => 'item-card'],
    'mod_easy_articles' => ['namespace' => 'Easy\\Module\\EasyArticles\\Site', 'helper' => 'EasyArticlesHelper', 'file' => 'articles', 'root' => 'mod-easy-articles', 'slider' => 'easySlider', 'cards' => 'teaser'],
];

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

require_once \dirname(__DIR__) . '/harness/ThisCopy.php';
ThisCopy::orRefuse(docroot: $docroot, parts: array_map(static fn (string $module): string => 'module:' . $module, array_keys(MODULES)));
require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';

$pass = 0;
$fail = 0;
$unmeasured = [];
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

// The site's configuration as this run names it: a database no one listens on, so nothing reaches one.
final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'screens_list_suite';
    public $password = '';
    public $db = 'screens_list_suite';
    public $dbprefix = 'x_';
    public $secret = 'screens-list-suite';
    public $live_site = '';
    public $debug = false;
    public $session_handler = 'none';
    public $lifetime = 15;
    public $offset = 'UTC';
    public $caching = 0;
    public $cache_handler = 'file';
    public $error_reporting = 'default';
    public $sitename = 'Site';
}

$_SERVER['HTTP_HOST'] = 'site.example';
$_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot);
require $docroot . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/Components.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';

use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\User;
use Joomla\CMS\WebAsset\WebAssetItem;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\Registry\Registry;

foreach (MODULES as $module => $own) {
    JLoader::registerNamespace($own['namespace'], $docroot . '/modules/' . $module . '/src');
}

JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $installed ? $component . '/src' : $component . '/administrator/src');

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
// A visitor who is not signed in: no account is looked up.
$app->loadIdentity(new User());
$app->loadLanguage();
$app->loadDocument();
// The template the layouts draw with (harness SiteTemplate): Joomla's own fallback, this database holding no styles.
SiteTemplate::pin(app: $app, db: new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']));

/**
 * The part of a module's form this suite is about, its fields as the module's own files write them: the card settings
 * of the module and of a tab, and the list of screens.
 */
function screens_form(string $module, array $data = []): Form
{
    static $made = 0;

    $folder = JPATH_ROOT . '/modules/' . $module;
    $manifest = simplexml_load_file($folder . '/' . $module . '.xml');
    $tab = simplexml_load_file($folder . '/forms/tab.xml');
    $card = $manifest->xpath('//fieldset[@name="style"]//field[@name="card"]')[0]->asXML();
    $list = $manifest->xpath('//fieldset[@name="advanced"]/field[@name="screens"]')[0]->asXML();
    $tabCard = $tab->xpath('//field[@name="card"]')[0]->asXML();
    $form = new Form('screens-suite-' . $module . '-' . ++$made, ['control' => 'jform']);
    $form->load('<form><fields name="params"><fieldset name="basic"><field name="tabs" type="subform" multiple="true" min="1" max="12" buttons="add,remove,move"'
        . ' layout="joomla.form.field.subform.repeatable"><form><fields>' . $tabCard . '</fields></form></field></fieldset>'
        . '<fieldset name="style">' . $card . '</fieldset><fieldset name="advanced">' . $list . '</fieldset></fields></form>');
    $form->bind(['params' => $data]);

    return $form;
}

/** The rows of the list as the form shows them: what each box holds. */
function rows_shown(Form $form): array
{
    $page = new DOMDocument();
    @$page->loadHTML('<?xml encoding="utf-8"?><div>' . preg_replace('#<template.*?</template>#s', '', (string) $form->getInput('screens', 'params')) . '</div>');
    $xpath = new DOMXPath($page);
    $rows = [];

    foreach ($xpath->query('//tr[contains(@class, "subform-repeatable-group")]') ?: [] as $row) {
        $box = static fn (string $name): string => (string) $xpath->evaluate('string(.//input[contains(@name, "[' . $name . ']")]/@value)', $row);
        $rows[] = [$box('key'), $box('name'), (string) $xpath->evaluate('string(.//select/option[@selected]/@value)', $row), $box('width')];
    }

    return $rows;
}

$row = static fn (string $key, string $name, string $side, mixed $width): array => ['key' => $key, 'name' => $name, 'side' => $side, 'width' => $width];
$rows = static fn (array ...$rows): array => array_combine(array_map(static fn (int $index): string => 'screens' . $index, array_keys($rows)), $rows);

foreach (MODULES as $module => $own) {
    echo "{$module}\n" . str_repeat('=', 70) . "\n";
    $app->getLanguage()->load($module, $installed ? JPATH_SITE : JPATH_ROOT . '/modules/' . $module);
    $screens = $own['namespace'] . '\\Helper\\Screens';
    // What the module's form saves of what was posted: the values, or its refusals.
    $saved = static function (array $posted) use ($module): array|string {
        $form = screens_form($module);
        $data = $form->process(['params' => $posted]);

        return \is_array($data) ? $data['params'] : implode('|', array_map(static fn ($error): string => $error instanceof Exception ? $error->getMessage() : (string) $error, $form->getErrors()));
    };

    // SL1
    $field = simplexml_load_file(JPATH_ROOT . '/modules/' . $module . '/' . $module . '.xml')->xpath('//fieldset[@name="advanced"]/*[1]')[0];
    $check('[SL1] the list is the first field of the Advanced tab: six rows at most, none at least, no default written in it', array_map(
        static fn (string $name): string => (string) $field[$name],
        ['name', 'type', 'min', 'max', 'multiple', 'default'],
    ), ['screens', 'screens', '0', '6', 'true', '']);

    // SL2
    $default = [['tablet', 'Tablet', 'smaller', '1023'], ['mobile', 'Mobile', 'smaller', '767']];
    $own2 = $rows($row('mobile', 'Phone & more', 'smaller', 500), $row('screen-0a0b0c0d', 'Wide', 'larger', 1600));
    $check('[SL2] ★ a module that holds no list shows the two screens it works with', [rows_shown(screens_form($module)), rows_shown(screens_form($module, ['card' => '{"base":{"radius":8}}']))], [$default, $default]);
    $check('[SL2] one that holds a list shows its rows', rows_shown(screens_form($module, ['screens' => $own2])), [['mobile', 'Phone & more', 'smaller', '500'], ['screen-0a0b0c0d', 'Wide', 'larger', '1600']]);
    $check('[SL2] ★ an emptied list shows no row, saved or brought back by a refused save', [rows_shown(screens_form($module, ['screens' => []])), rows_shown(screens_form($module, ['screens' => '']))], [[], []]);

    // SL3
    $kept = $saved(['screens' => $own2])['screens'] ?? null;
    $check('[SL3] a list is saved as it was posted', $kept, $own2);
    $check('[SL3] ★ an emptied list is saved as no rows', $saved(['screens' => '']), ['screens' => []]);
    $check('[SL3] a form without the list saves none: the module keeps to its default screens', $saved(['card' => '']), ['card' => '']);
    $given = array_values($saved(['screens' => $rows($row('', 'A', 'smaller', 900), $row('9"]{}', 'B', 'smaller', 800), $row('mobile', 'C', 'smaller', 700), $row('mobile', 'D', 'smaller', 600), $row('desktop', 'E', 'smaller', 500))])['screens'] ?? []);
    $check('[SL3] ★ a row without a key of its own gets one: none, one that is no key, another row\'s, the one All screens go by', [
        array_map(static fn (array $one): int => preg_match('/^screen-[0-9a-f]{8}$/', $one['key']), $given),
        $given[2]['key'] ?? '',
        \count(array_unique(array_column($given, 'key'))),
    ], [[1, 1, 0, 1, 1], 'mobile', 5]);
    $check('[SL3] ★ a name holds no markup and no more than forty characters', array_column($saved(['screens' => $rows($row('a', ' <b>Wide</b><script>x</script> ', 'smaller', 900), $row('b', str_repeat('Ωμ', 30), 'smaller', 800))])['screens'] ?? [], 'name'), ['Widex', str_repeat('Ωμ', 20)]);
    $check('[SL3] six rows at most', \count($saved(['screens' => $rows(...array_map(static fn (int $n): array => $row('s' . $n, 'S' . $n, 'smaller', 300 + $n), range(1, 9)))])['screens'] ?? []), 6);

    // SL4
    $refused = static fn (array ...$list): string => \is_string($answer = $saved(['screens' => $rows($row('tablet', 'Tablet', 'smaller', 1023), ...$list)])) ? $answer : 'saved';
    $check('[SL4] ★ a row without a name, without a width, of a width out of bounds, of a width already taken, or a From that leaves All screens no width is refused, with its place and the reason', [
        $refused($row('a', '  ', 'smaller', 700)),
        $refused($row('a', 'A', 'smaller', '')),
        $refused($row('a', 'A', 'larger', 5000)),
        $refused($row('a', 'A', 'smaller', 1023)),
        $refused($row('a', 'A', 'larger', 1024)),
        $refused($row('a', 'A', 'larger', 1025)),
    ], [
        'Screens, row 2: the name is missing.',
        'Screens, row 2: the width has to be from 240 to 3840 pixels.',
        'Screens, row 2: the width has to be from 240 to 3840 pixels.',
        'Screens, row 2: a row above it already has this width.',
        'Screens, row 2: the widest Up to screen ends at 1023 pixels, so a From screen starts at 1025 or wider.',
        'saved',
    ]);
    $check('[SL4] every such row in one answer', $refused($row('a', '', 'smaller', 700), $row('b', 'B', 'larger', 300)), 'Screens, row 2: the name is missing. Screens, row 3: the widest Up to screen ends at 1023 pixels, so a From screen starts at 1025 or wider.');
    $check('[SL4] the storefront reads such a list without the row', array_column($screens::of(new Registry(['screens' => $rows($row('tablet', 'Tablet', 'smaller', 1023), $row('a', '', 'smaller', 700), $row('b', 'B', 'larger', 300))])), 'key'), ['', 'tablet']);

    // SL5
    $helper = $own['namespace'] . '\\Helper\\' . $own['helper'];
    $look = $own['namespace'] . '\\Helper\\CardLook';
    $cards = json_encode(['base' => ['display' => 'slider', 'radius' => 3], 'bp' => ['screen-0a0b0c0d' => ['columns' => 6, 'radius' => 9]]]);
    $params = new Registry(['screens' => $own2, 'card' => $cards, 'tabs' => ['tabs0' => ['card' => '']]]);
    $tabs = [['key' => 'tab-0', 'kind' => 'categories', 'display' => 'slider', 'look' => []], ['key' => 'tab-1', 'kind' => 'categories', 'display' => 'grid', 'look' => $look::fromValue('{"base":{"display":"grid"}}')]];
    $rules = [$helper::responsiveCss(51, $params, $tabs), $helper::sliderCss(51, $params, $tabs), $helper::lookCss(51, $params, $tabs)];
    $runner = new ($own['namespace'] . '\\Dispatcher\\Dispatcher')((object) ['id' => 51, 'module' => $module, 'params' => ''], $app, $app->getInput());
    (new ReflectionProperty($runner, 'groups'))->setValue($runner, $tabs);
    (new ReflectionMethod($runner, 'registerAssets'))->invoke($runner, $params, 51);
    $inline = array_map(static fn (WebAssetItem $asset): string => (string) $asset->getOption('content'), $app->getDocument()->getWebAssetManager()->getAssets('style'));
    $check('[SL5] ★ the dispatcher puts the rules of the module\'s own list on the page', array_map(
        static fn (string $css): array => [str_contains($css, '(max-width:500px)') || str_contains($css, '(min-width:1600px)'), str_contains($css, '767') || str_contains($css, '1023'), \in_array($css, $inline, true)],
        $rules,
    ), array_fill(0, 3, [true, false, true]));

    // SL8
    $given = [];

    foreach (['', '{', '{"columns":"4","radius":6,"gap":""}', '{"base":{"loop":true,"dots":"0","columns":99999,"other":1},"bp":{"mobile":{"columns":2,"display":"grid"},"tablet":[],"No key":{"columns":3}}}'] as $value) {
        $form = screens_form($module, ['card' => $value, 'tabs' => ['tabs0' => ['card' => $value]]]);
        preg_match_all('/value="([^"]*)" data-look-store/', $form->getInput('card', 'params') . $form->getInput('tabs', 'params'), $found);
        $given[] = array_values(array_unique(array_map(html_entity_decode(...), \array_slice($found[1], 0, 2))));
    }

    $check('[SL8] ★ the card settings of the module and of a tab get the level as it is read from what is stored', $given, [
        ['{"base":{},"bp":{}}'],
        ['{"base":{},"bp":{}}'],
        ['{"base":{"columns":4,"radius":[6,6,6,6]},"bp":{}}'],
        ['{"base":{"columns":8,"loop":"1","dots":"0"},"bp":{"mobile":{"columns":2}}}'],
    ]);

    if (HeadlessChrome::binary() === '') {
        $unmeasured = ['[SL6]', '[SL7]'];

        continue;
    }

    // SL6
    $card = json_encode(['base' => ['columns' => 5], 'bp' => ['tablet' => ['columns' => 3], 'mobile' => ['radius' => 2]]]);
    $form = screens_form($module, ['card' => $card, 'tabs' => ['tabs0' => ['card' => json_encode(['bp' => ['mobile' => ['gap' => 4], 'tablet' => ['gap' => 6]]])]]]);
    $inputs = implode('', array_map(static fn (string $name): string => '<div id="' . $name . '">' . $form->getInput($name, 'params') . '</div>', ['tabs', 'card', 'screens']));
    $script = static fn (string $file): string => str_replace('</script', '<\\/script', (string) file_get_contents($file));
    $page = '<!doctype html><meta charset="utf-8"><title>form</title><form id="form">' . $inputs . '</form>'
        . '<script type="module">' . $script(JPATH_ROOT . '/media/system/js/fields/joomla-field-subform.js') . '</script>'
        . '<script>' . $script(JPATH_ROOT . '/media/' . $module . '/js/look-editor.min.js') . '</script>';
    $steps = <<<'JS'
        (async () => { try {
            const $ = (selector, from = document) => from.querySelector(selector);
            const all = (selector, from = document) => Array.from(from.querySelectorAll(selector));
            const settled = () => new Promise((done) => setTimeout(done, 30));
            const editorsIn = () => [$('#card [data-look-editor]'), ...all('#tabs joomla-field-subform [data-look-editor]')];
            const buttons = (editor) => all('[data-look-device]', editor).map((button) => $('[data-look-device-label]', button)?.textContent ?? 'All');
            const rowOf = (name) => all('#screens .subform-repeatable-group').find((row) => $('[name$="[name]"]', row).value === name);
            const type = async (input, value) => { input.value = value; input.dispatchEvent(new Event(input.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true })); await settled(); };
            const pick = (editor, label) => all('[data-look-device]', editor).find((button) => button.textContent.trim() === label).click();
            const set = (editor, key, value) => { const box = $('[data-look-field="' + key + '"]', editor); box.value = value; box.dispatchEvent(new Event('input', { bubbles: true })); box.dispatchEvent(new Event('change', { bubbles: true })); };
            const stored = (editor) => JSON.parse($('[data-look-store]', editor).value || '{}');
            const out = {};
            const [own, tab] = editorsIn();

            await settled();
            out.start = editorsIn().map(buttons);

            // Another name and another width, while it is the screen being edited.
            pick(own, 'Tablet');
            out.columnsBefore = $('[data-look-field="columns"]', own).value;
            await type($('[name$="[name]"]', rowOf('Tablet')), 'Small "laptops" <b>');
            await type($('[name$="[width]"]', rowOf('Small "laptops" <b>')), '1100');
            out.renamed = editorsIn().map(buttons);
            out.columnsAfter = $('[data-look-field="columns"]', own).value;
            out.note = $('[data-look-note]', own).textContent;

            // A new row: no button until it has a name and a width; then what is set for it is under its key.
            $('#screens .group-add').click();
            await settled();
            out.addedEmpty = buttons(own).length;
            const fresh = all('#screens .subform-repeatable-group').find((row) => $('[name$="[name]"]', row).value === '');
            await type($('[name$="[name]"]', fresh), 'Wide');
            await type($('[name$="[side]"]', fresh), 'larger');
            await type($('[name$="[width]"]', fresh), '1600');
            out.added = editorsIn().map(buttons);
            out.key = $('[name$="[key]"]', fresh).value;
            pick(own, 'Wide');
            out.wideNote = $('[data-look-note]', own).textContent;
            out.wideColumns = $('[data-look-field="columns"]', own).placeholder;
            out.wideChoice = $('[data-look-field="style"]', own).options[0].textContent;
            set(own, 'columns', '7');
            pick(tab, 'Wide');
            set(tab, 'gap', '30');
            // A row being written over keeps what was set for it.
            await type($('[name$="[name]"]', fresh), '');
            out.unnamed = buttons(own).length;
            await type($('[name$="[name]"]', fresh), 'Wall');
            pick(own, 'Wall');
            out.wallColumns = $('[data-look-field="columns"]', own).value;

            // A tab added now has the screens as they stand.
            $('#tabs .group-add').click();
            await settled();
            out.newTab = buttons(editorsIn()[2]);

            // A removed row takes what was set for it out of the values submitted, at every level.
            pick(tab, 'Mobile');
            $('.group-remove', rowOf('Mobile')).click();
            await settled();
            out.removed = editorsIn().map(buttons);
            out.tabDevice = $('[data-look-device][aria-pressed="true"]', tab).dataset.lookDevice;
            out.values = editorsIn().slice(0, 2).map(stored);
            out.posted = new URLSearchParams(new FormData($('#form'))).toString();

            return out;
        } catch (error) { return { error: String(error && error.stack || error) }; } })()
        JS;
    $seen = HeadlessChrome::session($page, static fn (HeadlessChromeTab $tab): mixed => $tab->evaluate($steps));
    $read = static fn (string $what): mixed => $seen[$what] ?? ($seen['error'] ?? null);
    $key = (string) ($seen['key'] ?? '');
    $check('[SL6] the buttons of the module\'s card settings and of the tab\'s are the list\'s rows', $read('start'), [['All', 'Tablet', 'Mobile'], ['All', 'Tablet', 'Mobile']]);
    $check('[SL6] ★ another name and width: the buttons follow at once, the settings stay', [$read('renamed'), $read('columnsBefore'), $read('columnsAfter'), $read('note')], [
        [['All', 'Small "laptops" <b>', 'Mobile'], ['All', 'Small "laptops" <b>', 'Mobile']], '3', '3',
        'Screens up to 1100px: what you fill in here changes there; the rest stays as on wider screens.',
    ]);
    $check('[SL6] ★ a new row has its button once it has a name and a width, and a key of its own', [$read('addedEmpty'), $read('added'), preg_match('/^screen-[0-9a-f]{8}$/', $key)], [3, [['All', 'Small "laptops" <b>', 'Mobile', 'Wide'], ['All', 'Small "laptops" <b>', 'Mobile', 'Wide']], 1]);
    $check('[SL6] a From screen says what it covers and follows All screens', [$read('wideNote'), $read('wideColumns'), $read('wideChoice')], [
        'Screens from 1600px: what you fill in here changes there; the rest stays as on narrower screens.', '5', '- As on narrower screens -',
    ]);
    $check('[SL6] a row without its name for a while keeps what was set for it', [$read('unnamed'), $read('wallColumns')], [3, '7']);
    $check('[SL6] a tab added before the save has the screens as they stand', $read('newTab'), ['All', 'Small "laptops" <b>', 'Mobile', 'Wall']);
    $check('[SL6] ★ a removed row: its button goes everywhere, its settings leave the values submitted, the others stay', [$read('removed'), $read('tabDevice'), $read('values')], [
        array_fill(0, 3, ['All', 'Small "laptops" <b>', 'Wall']), '',
        [['base' => ['columns' => 5], 'bp' => ['tablet' => ['columns' => 3], $key => ['columns' => 7]]], ['base' => [], 'bp' => ['tablet' => ['gap' => 6], $key => ['gap' => 30]]]],
    ]);
    parse_str((string) $read('posted'), $posted);
    $params = $saved($posted['jform']['params'] ?? []);
    $check('[SL6] ★ the module\'s form saves what was posted: the rows with their keys', \is_array($params) ? array_map(static fn (array $one): array => [$one['key'], $one['name'], $one['side'], $one['width']], array_values($params['screens'])) : $params, [
        ['tablet', 'Small "laptops"', 'smaller', 1100], [$key, 'Wall', 'larger', 1600],
    ]);
    $registry = new Registry(\is_array($params) ? $params : []);
    $css = $helper::responsiveCss(42, $registry, [['key' => 'tab-0', 'display' => 'grid', 'look' => $look::fromValue($params['tabs']['tabs0']['card'] ?? '')]]);
    $check('[SL6] ★ and the storefront has each setting on its own screen', preg_replace(['/\.mod-[^{]*\{/', '/--mod-[a-z-]*-(gap|columns)/'], ['{', '$1'], $css), '{gap:16px;columns:5}@media (max-width:1100px){{gap:6px;columns:3}}@media (min-width:1600px){{gap:30px;columns:7}}');

    // SL7
    $lists = [
        42 => ['screens' => $rows($row('mobile', 'Phone', 'smaller', 600), $row('screen-0a0b0c0d', 'Wide', 'larger', 1600)), 'card' => json_encode(['base' => ['display' => 'slider', 'perView' => 2, 'dots' => '1'], 'bp' => ['mobile' => ['dots' => '0'], 'screen-0a0b0c0d' => ['perView' => 4]]])],
        43 => ['card' => json_encode(['base' => ['display' => 'slider', 'dots' => '1'], 'bp' => ['tablet' => ['arrows' => '0'], 'mobile' => ['arrows' => '1', 'dots' => '0']]])],
    ];
    $style = (string) file_get_contents(JPATH_ROOT . '/media/' . $module . '/css/keen-slider.min.css') . (string) file_get_contents(JPATH_ROOT . '/media/' . $module . '/css/' . $own['file'] . '.min.css');
    $body = '';

    foreach ($lists as $id => $settings) {
        $registry = new Registry($settings + ['tabs' => ['tabs0' => ['card' => '']]]);
        $tabs = [['key' => 'tab-0', 'display' => 'slider', 'look' => []]];
        $bands = $look::bands(resolved: $look::resolve(levels: [$look::level($registry->toArray()), []], screens: $screens::of($registry)), screens: $screens::of($registry));
        $style .= $helper::sliderCss($id, $registry, $tabs) . $helper::lookCss($id, $registry, $tabs);
        // The slider as the module's layout draws it, for four cards.
        $going = static fn (string $control): string => implode(' ', array_map(static fn (array $band): string => $band['key'] === '' ? 'desktop' : $band['key'], array_filter($bands, static fn (array $band): bool => 4 <= $band['perView'] || !$band[$control])));
        $body .= '<div class="' . $own['root'] . ' ' . $own['root'] . '-' . $id . '" data-' . $own['root'] . '><div class="panel" data-panel="tab-0"><div class="slider" id="s' . $id . '" data-slider data-state="idle" data-no-arrows="' . $going('arrows') . '" data-no-dots="' . $going('dots') . '"'
            . ' data-bands="' . htmlspecialchars((string) json_encode($bands)) . '"><button type="button" class="arrow arrow-prev" data-action="slider-prev">p</button><div class="track keen-slider" data-slider-track>'
            . str_repeat('<div class="slide keen-slider__slide"><article class="' . $own['cards'] . '" data-look="' . $id . '-tab-0">c</article></div>', 4)
            . '</div><button type="button" class="arrow arrow-next" data-action="slider-next">n</button><div class="dots" data-slider-dots>' . str_repeat('<button type="button" class="dot" data-action="slider-dot">.</button>', 4) . '</div></div></div></div>';
    }

    $page = '<!doctype html><meta charset="utf-8"><title>page</title><style>' . $style . '</style>' . $body
        . '<script>' . $script(JPATH_ROOT . '/media/' . $module . '/js/keen-slider.min.js') . '</script><script>' . $script(JPATH_ROOT . '/media/' . $module . '/js/' . $own['file'] . '.min.js') . '</script>';
    $measured = HeadlessChrome::session($page, static function (HeadlessChromeTab $tab) use ($own): array {
        $out = [];

        foreach ([1700, 1600, 1599, 1024, 1023, 800, 767, 601, 600, 400] as $width) {
            $tab->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 800, 'deviceScaleFactor' => 1, 'mobile' => false]);
            $tab->wait(700);
            $out[$width] = $tab->evaluate('[42, 43].map((id) => { const slider = document.getElementById("s" + id); const of = (selector) => getComputedStyle(slider.querySelector(selector)).display !== "none" ? 1 : 0;'
                . ' return [slider.' . $own['slider'] . '?.options.slides.perView, of(".arrow"), of(".dots")].join(" "); })');
        }

        return $out;
    });
    // Cards side by side, arrows shown, dots shown: the first module is at 600 and from 1600, the second at 1023 and 767.
    $check('[SL7] ★ two modules of different lists on one page: each slider keeps to the screens of its own', $measured, [
        1700 => ['4 0 0', '3 1 1'], 1600 => ['4 0 0', '3 1 1'], 1599 => ['2 1 1', '3 1 1'], 1024 => ['2 1 1', '3 1 1'], 1023 => ['2 1 1', '2 0 1'],
        800 => ['2 1 1', '2 0 1'], 767 => ['2 1 1', '1 1 0'], 601 => ['2 1 1', '1 1 0'], 600 => ['1 1 0', '1 1 0'], 400 => ['1 1 0', '1 1 0'],
    ]);
}

echo ($fail ? "  {$fail} FAILED, " : '  ') . "{$pass}/" . ($pass + $fail) . " passed\n";
exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
