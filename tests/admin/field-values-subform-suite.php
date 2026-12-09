<?php

/**
 * AN ITEM FIELD'S VALUES ARE JOOMLA'S SUBFORM, ON THE STORAGE THEY HAD.
 *
 * The Values tab of an item field is the form's own field `values`, Joomla's repeatable subform: one row per value, a
 * plus button that adds one, a minus button that removes one, arrows that move one, in the order the shop shows them.
 * A row holds the value's name in each language, its code and, for a type with settings of its own per value (its
 * params/value.xml), those settings, on every row, a new one too. The subform posts the whole list (with no row, its
 * empty input), so the save writes the rows in their order and removes the stored values the list leaves out; a save
 * that leaves the list out, a REST one, keeps the values as they are. The values are stored as before, through
 * ItemFieldValueService: the rows read from it are the rows the form draws, and the rows the form posts are the
 * fields it writes.
 *
 *   [FV1] ★ the tab is the form's fieldset `values`: Joomla's subform, repeatable, buttons add, remove and move; a row is
 *         the id, the name in each language (a {language: name} map) and the code; the screen draws the fieldset, and
 *         no template, script or stylesheet of the component's own is left for it.
 *   [FV2] ★ the type's settings of a value join the row: the choice type's swatch colours and swatch image on every
 *         row, the template row of a new one included; a type with none adds none; a form asked for again holds them
 *         once.
 *   [FV3] ★ drawn the Joomla way: Joomla's subform element with its add, remove and move buttons, one group per value,
 *         the template of a new row, and the empty input in front that makes a list with no row a list.
 *   [FV4] ★ save and reload: values read from the service, drawn, posted as a browser posts the drawn page and passed
 *         through the form's filter, give back the fields the service wrote: the names per language, the code, the
 *         type's settings and the place; a moved row takes its new place, a new row with a name is created, a new
 *         blank row is skipped, a removed row's value is left out and removed, a list with no row removes every value,
 *         and a save without the list keeps them.
 *   [FV5] ★ type change: the reload binds the posted rows to the form of the new type, every row kept with its names
 *         and code, the new type's settings on each and a type with none showing none.
 *   [FV6] the REST API: a write that carries `values` is refused, a PATCH no longer sends the stored values back, and
 *         the old list of removed values is gone from the shipped code.
 *   [FV7] the words: the code says what it is for, where it is used and what an empty one means, with no example; the
 *         name and the tab's help in plain words; the old editor's sentences gone; no long dash.
 *
 * Joomla's administrator application, with a database that answers two languages and nothing else. The forms are the
 * component's own files, drawn and filtered by Joomla's Form; nothing is written to a shop.
 *
 *   php tests/admin/field-values-subform-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/field-values-subform-suite.php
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
$adminTmpl = $installed ? $component . '/tmpl' : $component . '/administrator/tmpl';
$choice = $installed ? $docroot . '/plugins/alfa-item-fields/choice' : $component . '/plugins/alfa-item-fields/choice';
$apiSrc = $installed ? $docroot . '/api/components/com_alfa/src' : $component . '/api/src';
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!is_file($adminLanguage) || !is_file($choice . '/params/value.xml')) {
    fwrite(STDERR, "The administrator's language file or the choice type's value settings are not where this copy keeps them.\n");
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

echo "An item field's values are Joomla's subform, on the storage they had\n" . str_repeat('=', 70) . "\n";

final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'field_values_suite';
    public $password = '';
    public $db = 'field_values_suite';
    public $dbprefix = 'x_';
    public $secret = 'field-values-suite';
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

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=itemfield&layout=edit&id=3';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Model\ItemfieldModel;
use Joomla\CMS\Form\Form;

/**
 * A shop's database with two content languages, English the default and Greek: the languages' reads answer them,
 * every other read answers nothing.
 */
final class FieldValuesSuiteDatabase extends \Joomla\Database\Mysqli\MysqliDriver
{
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

    public function getVersion()
    {
        return '8.0.30';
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

    public function getTableList()
    {
        return [];
    }

    private function languages(): bool
    {
        return str_contains((string) $this->sql, '#__languages');
    }

    public function loadObjectList($key = '', $class = \stdClass::class)
    {
        if (!$this->languages()) {
            return [];
        }

        return [
            (object) ['lang_id' => 1, 'lang_code' => 'en-GB', 'title' => 'English', 'title_native' => 'English', 'sef' => 'en', 'image' => 'en_gb', 'published' => 1, 'access' => 1, 'ordering' => 1],
            (object) ['lang_id' => 2, 'lang_code' => 'el-GR', 'title' => 'Greek', 'title_native' => 'Ελληνικά', 'sef' => 'el', 'image' => 'el_gr', 'published' => 1, 'access' => 1, 'ordering' => 2],
        ];
    }

    public function loadColumn($offset = 0)
    {
        return $this->languages() && str_contains((string) $this->sql, 'lang_code') ? ['en-GB', 'el-GR'] : [];
    }

    public function loadResult()
    {
        return null;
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

    public function loadRow()
    {
        return null;
    }

    public function loadRowList($index = null)
    {
        return [];
    }

    public function execute()
    {
        return true;
    }
}

$container = \Joomla\CMS\Factory::getContainer();
$resources = new ReflectionProperty(\Joomla\DI\Container::class, 'resources');
$resources->setValue($container, [\Joomla\Database\DatabaseInterface::class => new \Joomla\DI\ContainerResource(
    $container,
    new FieldValuesSuiteDatabase(),
    \Joomla\DI\ContainerResource::SHARE | \Joomla\DI\ContainerResource::PROTECT,
)] + $resources->getValue($container));
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;
$app->loadLanguage();
$language = $app->getLanguage();
$english = array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($adminLanguage, false, INI_SCANNER_RAW) ?: []);
$strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
$strings->setValue($language, $english + $strings->getValue($language));
$app->loadDocument();
(new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
    ->setValue($app, (object) ['template' => 'atum', 'params' => new \Joomla\Registry\Registry(), 'parent' => '', 'inheritable' => 0]);
$app->set('themeInherits', '');
(new ReflectionProperty(\Joomla\CMS\Component\ComponentHelper::class, 'components'))->setValue(null, [
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_media' => new \Joomla\CMS\Component\ComponentRecord(['id' => 2, 'option' => 'com_media', 'enabled' => 1, 'params' => '{"image_extensions":"jpg,png,webp","restrict_uploads_extensions":"jpg,png,webp"}']),
]);

// The model's own steps, by reflection: the type's settings added to the row, a value read as a row, a row as the
// fields the service writes, and the values a posted list leaves out.
$method = static fn (string $name): ReflectionMethod => new ReflectionMethod(ItemfieldModel::class, $name);
$addValueSettings = static fn (Form $form, ?string $folder): mixed => $method('addValueSettings')->invoke(null, $form, $folder);
$formRow = static fn (array $value): array => $method('formRow')->invoke(null, $value);
$serviceFields = static fn (array $row, int $ordering): ?array => $method('serviceFields')->invoke(null, $row, $ordering);
$leftOut = static fn (array $storedIds, array $rows): array => $method('leftOut')->invoke(null, $storedIds, $rows);

/**
 * The item field's form, as the model builds it for a type's folder. Joomla keeps a subform's row form by its name for
 * the request, where one form is built for one type; each form here is another request's, so the kept ones go.
 */
$formFor = static function (?string $folder, string $name = 'com_alfa.itemfield.suite') use ($formsDir, $addValueSettings): Form {
    static $made = 0;
    (new ReflectionProperty(Form::class, 'forms'))->setValue(null, []);
    $form = new Form($name . '.' . ++$made, ['control' => 'jform']);
    $form->loadFile($formsDir . '/itemfield.xml');
    $addValueSettings($form, $folder);

    return $form;
};

/** What a browser posts for a drawn form: every named control outside a template, in the page's order. */
$posted = static function (DOMDocument $document): array {
    $xpath = new DOMXPath($document);
    $pairs = [];

    foreach ($xpath->query('//*[self::input or self::select or self::textarea][@name]') as $control) {
        if ($xpath->query('ancestor::template', $control)->length > 0 || $control->hasAttribute('disabled')) {
            continue;
        }

        $type = strtolower($control->getAttribute('type'));

        if (\in_array($type, ['checkbox', 'radio'], true) && !$control->hasAttribute('checked')) {
            continue;
        }

        $value = match ($control->nodeName) {
            'textarea' => $control->textContent,
            'select' => (string) ($xpath->query('.//option[@selected]', $control)->item(0) ?? $xpath->query('.//option', $control)->item(0))?->getAttribute('value'),
            default => $control->getAttribute('value'),
        };
        $pairs[] = rawurlencode($control->getAttribute('name')) . '=' . rawurlencode($value);
    }

    parse_str(implode('&', $pairs), $out);

    return (array) ($out['jform'] ?? []);
};
$dom = static function (string $html): DOMDocument {
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><form>' . $html . '</form>');

    return $document;
};

// The values a field holds, as ItemFieldValueService::read() gives them.
$read = [
    ['id' => 11, 'item_field_id' => 3, 'code' => 'navy', 'state' => 1, 'ordering' => 0,
        'params' => ['swatch_colors' => ['swatch_colors0' => ['code' => '#000080', 'label' => 'Navy']], 'swatch_image' => 'images/navy.png'],
        'translations' => ['en_gb' => ['name' => 'Navy', 'alias' => 'navy'], 'el_gr' => ['name' => 'Μπλε', 'alias' => 'mple']]],
    ['id' => 12, 'item_field_id' => 3, 'code' => null, 'state' => 0, 'ordering' => 1,
        'params' => [],
        'translations' => ['en_gb' => ['name' => 'White', 'alias' => 'white'], 'el_gr' => ['name' => '', 'alias' => '']]],
];

// [FV1]
echo "FV1 the tab is Joomla's subform\n";
$xml = simplexml_load_file($formsDir . '/itemfield.xml');
$values = $xml->xpath('//fieldset[@name="values"]/field[@name="values"]')[0] ?? null;
$rowFields = array_map(static fn (SimpleXMLElement $field): array => array_filter([
    'name' => (string) $field['name'], 'type' => (string) $field['type'], 'filter' => (string) $field['filter'],
    'maxlength' => (string) $field['maxlength'], 'multilingual_table' => (string) $field['multilingual_table'],
], static fn (string $value): bool => $value !== ''), $values?->xpath('form/field') ?: []);
$check('[FV1] ★ the field values: Joomla\'s subform, repeatable, add, remove and move; a row of the id, the name per language and the code', [
    (string) ($values['type'] ?? ''), (string) ($values['multiple'] ?? ''), (string) ($values['layout'] ?? ''), (string) ($values['buttons'] ?? ''),
    $rowFields,
], ['subform', 'true', 'joomla.form.field.subform.repeatable', 'add,remove,move', [
    ['name' => 'id', 'type' => 'hidden', 'filter' => 'integer'],
    ['name' => 'name', 'type' => 'MultilingualText', 'filter' => 'safehtml', 'maxlength' => '255'],
    ['name' => 'code', 'type' => 'text', 'maxlength' => '64'],
]]);
$screen = (string) file_get_contents($adminTmpl . '/itemfield/edit.php');
$view = (string) file_get_contents($adminSrc . '/View/Itemfield/HtmlView.php');
$check('[FV1] ★ the screen draws the form\'s fieldset; no template, script, stylesheet or view data of its own is left for the values', [
    str_contains($screen, "<?php echo \$this->form->renderFieldset('values'); ?>"),
    str_contains($screen, "\$ignoreFieldsets = ['general', 'publish', 'showon', 'values'];"),
    str_contains($screen, "loadTemplate('values')"),
    is_file($adminTmpl . '/itemfield/edit_values.php'),
    preg_match('/valueXmlPath|contentLanguages|value-row|deleted-value-ids/', $view . $screen),
], [true, true, false, false, 0]);

// [FV2]
echo "FV2 the type's settings of a value join the row\n";
$noSettings = sys_get_temp_dir() . '/field-values-suite-type-' . getmypid();
@mkdir($noSettings . '/params', 0700, true);
file_put_contents($noSettings . '/params/params.xml', '<?xml version="1.0" encoding="utf-8"?><form/>');
$rowOf = static fn (Form $form): array => array_map(
    static fn (SimpleXMLElement $field): string => (string) $field['name'] . ':' . (string) $field['type'],
    $form->getXml()->xpath('//field[@name="values"]/form/fields[@name="valueparams"]//fieldset/field') ?: [],
);
$choiceForm = $formFor($choice);
$addValueSettings($choiceForm, $choice);
$check('[FV2] ★ the choice type\'s swatch colours and swatch image on the row, once however often the form is asked for; a type with none adds none', [
    $rowOf($choiceForm),
    \count($choiceForm->getXml()->xpath('//field[@name="values"]/form/fields[@name="valueparams"]') ?: []),
    $rowOf($formFor($noSettings)),
    $rowOf($formFor(null)),
], [['swatch_colors:subform', 'swatch_image:media'], 1, [], []]);

// [FV3]
echo "FV3 drawn the Joomla way\n";
$choiceForm->bind(['id' => 3, 'type' => 'choice', 'values' => array_map($formRow, $read)]);
$drawn = $choiceForm->renderFieldset('values');
$page = $dom($drawn);
$xpath = new DOMXPath($page);
// The values' own subform; a type's setting may be a subform of its own inside a row.
$outer = '//joomla-field-subform[@name="jform[values]"]';
$element = $xpath->query($outer)->item(0);
$groups = $xpath->query($outer . '/div[contains(@class, "subform-repeatable-group")]');
$template = $xpath->query($outer . '/template/div[contains(@class, "subform-repeatable-group")]')->item(0);
$names = static fn (?DOMNode $scope): array => $scope === null ? [] : array_values(array_unique(array_map(
    static fn (DOMElement $control): string => (string) preg_replace('/^jform\[values\]\[values(\d+|X)\]/', '', $control->getAttribute('name')),
    iterator_to_array((new DOMXPath($scope->ownerDocument))->query('.//*[self::input or self::select or self::textarea][@name]', $scope)),
)));
$check('[FV3] ★ Joomla\'s subform element with its buttons, the empty input in front, one group per value with its buttons', [
    $element?->getAttribute('name'),
    [$element?->getAttribute('button-add'), $element?->getAttribute('button-remove'), $element?->getAttribute('button-move')],
    $xpath->query('//input[@type="hidden"][@name="jform[values]"][@value=""]')->length,
    $groups->length,
    array_map(static fn (DOMElement $group): array => array_map(
        static fn (DOMElement $button): string => (string) preg_replace('/^(group-[a-z-]+).*$/', '$1', $button->getAttribute('class')),
        iterator_to_array((new DOMXPath($group->ownerDocument))->query('./div[contains(@class, "btn-toolbar")]//button', $group)),
    ), iterator_to_array($groups)),
], ['jform[values]', ['.group-add', '.group-remove', '.group-move'], 1, 2, array_fill(0, 2, ['group-add', 'group-remove', 'group-move', 'group-move-up', 'group-move-down'])]);
$wanted = ['[id]', '[name][en_gb]', '[name][el_gr]', '[code]', '[valueparams][swatch_colors]', '[valueparams][swatch_colors][swatch_colors0][code]', '[valueparams][swatch_colors][swatch_colors0][label]', '[valueparams][swatch_image]'];
$check('[FV3] ★ a saved row and a new row\'s template carry the same controls: the id, the name in each language, the code and the type\'s settings', [
    array_values(array_intersect($names($groups->item(0)), $wanted)),
    array_values(array_intersect($names($template), ['[id]', '[name][en_gb]', '[name][el_gr]', '[code]', '[valueparams][swatch_colors]', '[valueparams][swatch_image]'])),
], [$wanted, ['[id]', '[name][en_gb]', '[name][el_gr]', '[code]', '[valueparams][swatch_colors]', '[valueparams][swatch_image]']]);

// [FV4]
echo "FV4 save and reload\n";
$filtered = static fn (array $post): array => $formFor($choice)->filter($post);
$fieldsOf = static function (array $data) use ($serviceFields): array {
    $out = [];
    $ordering = 0;

    foreach (array_values(array_map(static fn (mixed $row): array => (array) $row, (array) ($data['values'] ?? []))) as $row) {
        $fields = $serviceFields($row, $ordering);

        if ($fields !== null) {
            $out[] = ['id' => (int) ($row['id'] ?? 0)] + $fields;
            $ordering++;
        }
    }

    return $out;
};
$navy = ['id' => 11, 'ordering' => 0, 'name_en_gb' => 'Navy', 'name_el_gr' => 'Μπλε', 'code' => 'navy',
    'valueparams' => ['swatch_colors' => ['swatch_colors0' => ['code' => '#000080', 'label' => 'Navy']], 'swatch_image' => 'images/navy.png']];
$white = ['id' => 12, 'ordering' => 1, 'name_en_gb' => 'White', 'name_el_gr' => '', 'code' => ''];
$saved = $fieldsOf($filtered($posted($page)));
$check('[FV4] ★ drawn from the service\'s values and posted unchanged, the rows give back the fields it wrote, the names, the code, the type\'s settings and the place; no published state is sent, so each keeps its own', [
    array_map(static fn (array $fields): array => array_diff_key($fields, ['valueparams' => true]), $saved),
    $saved[0]['valueparams'] ?? null,
    array_key_exists('state', $saved[0] ?? []) || array_key_exists('state', $saved[1] ?? []),
], [[array_diff_key($navy, ['valueparams' => true]), $white], $navy['valueparams'], false]);

// The browser's changes, made on the drawn page as Joomla's subform script makes them: the second row moved above
// the first, a new row from the template with a name, another left blank, then the first value's row removed.
$moved = $dom($drawn);
$movedPath = new DOMXPath($moved);
$rows = $movedPath->query($outer . '/div[contains(@class, "subform-repeatable-group")]');
$rows->item(0)->parentNode->insertBefore($rows->item(1), $rows->item(0));
$check('[FV4] ★ moved: the second value is saved first, the first second', array_map(
    static fn (array $fields): array => [$fields['id'], $fields['ordering']],
    $fieldsOf($filtered($posted($moved))),
), [[12, 0], [11, 1]]);
$added = $dom($drawn);
$addedPath = new DOMXPath($added);
$templateHtml = $added->saveHTML($addedPath->query($outer . '/template/div[contains(@class, "subform-repeatable-group")]')->item(0));

foreach (['values2' => 'Red', 'values3' => ''] as $group => $name) {
    $fresh = $dom(str_replace('valuesX', $group, $templateHtml));
    $node = $added->importNode((new DOMXPath($fresh))->query('//div[contains(@class, "subform-repeatable-group")]')->item(0), true);
    $addedPath->query($outer)->item(0)->insertBefore($node, $addedPath->query($outer . '/template')->item(0));
    (new DOMXPath($added))->query('//input[@name="jform[values][' . $group . '][name][en_gb]"]')->item(0)?->setAttribute('value', $name);
}

$check('[FV4] ★ added: a new row with a name is created after the others, published, a new row left blank is not saved', array_map(
    static fn (array $fields): array => [$fields['id'], $fields['ordering'], $fields['name_en_gb'], $fields['code'] ?? null],
    $fieldsOf($filtered($posted($added))),
), [[11, 0, 'Navy', 'navy'], [12, 1, 'White', ''], [0, 2, 'Red', '']]);
$removed = $dom($drawn);
$removedPath = new DOMXPath($removed);
$first = $removedPath->query($outer . '/div[contains(@class, "subform-repeatable-group")]')->item(0);
$first->parentNode->removeChild($first);
$afterRemoval = $filtered($posted($removed));
$check('[FV4] ★ removed: the value whose row is gone is left out and removed, the other moves to the first place', [
    $leftOut([11, 12], array_values((array) $afterRemoval['values'])),
    array_map(static fn (array $fields): array => [$fields['id'], $fields['ordering']], $fieldsOf($afterRemoval)),
], [[11], [[12, 0]]]);
$emptied = $dom($drawn);
$emptiedPath = new DOMXPath($emptied);

foreach (iterator_to_array($emptiedPath->query($outer . '/div[contains(@class, "subform-repeatable-group")]')) as $group) {
    $group->parentNode->removeChild($group);
}

$none = $filtered($posted($emptied));
$check('[FV4] ★ a list with no row still posts the list, so every stored value is removed; a save without the list keeps them', [
    \array_key_exists('values', $none),
    $none['values'] ?? null,
    $leftOut([11, 12], (array) ($none['values'] ?? [])),
    \array_key_exists('values', $filtered(['id' => 3, 'type' => 'choice'])),
    str_contains((string) file_get_contents($adminSrc . '/Model/ItemfieldModel.php'), "if (\\is_array(\$data['values'] ?? null)) {\n            \$this->saveValues(fieldId: \$currentId, rows: \$data['values']);"),
], [true, [], [11, 12], false, true]);

// [FV5]
echo "FV5 type change\n";
$kept = $filtered($posted($added));
$reloaded = static function (?string $folder) use ($formFor, $kept): DOMXPath {
    $form = $formFor($folder);
    $form->bind(['id' => 0, 'type' => 'choice'] + $kept);
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><form>' . $form->renderFieldset('values') . '</form>');

    return new DOMXPath($document);
};
$withSettings = $reloaded($choice);
$without = $reloaded($noSettings);
$valuesOf = static fn (DOMXPath $path, string $control): array => array_values(array_map(
    static fn (DOMElement $input): string => $input->getAttribute('value'),
    array_filter(
        iterator_to_array($path->query($outer . '/div//input[@name]')),
        static fn (DOMElement $input): bool => preg_match('/^jform\[values\]\[values\d+\]' . preg_quote($control, '/') . '$/', $input->getAttribute('name')) === 1,
    ),
));
$check('[FV5] ★ the reload keeps every posted row with its names and code; the new type\'s settings on each row, none for a type that has none', [
    $valuesOf($withSettings, '[name][en_gb]'),
    $valuesOf($withSettings, '[code]'),
    $withSettings->query($outer . '/div//*[contains(@name, "[valueparams][swatch_image]")]')->length,
    $valuesOf($without, '[name][en_gb]'),
    $without->query('//*[contains(@name, "[valueparams]")]')->length,
], [['Navy', 'White', 'Red', ''], ['navy', '', '', ''], 4, ['Navy', 'White', 'Red', ''], 0]);
@unlink($noSettings . '/params/params.xml');
@rmdir($noSettings . '/params');
@rmdir($noSettings);

// [FV6]
echo "FV6 the REST API\n";
$api = (string) file_get_contents($apiSrc . '/Controller/ItemfieldsController.php');
$shipped = '';

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($installed ? $component : $component . '/administrator', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile() && \in_array($file->getExtension(), ['php', 'xml', 'js'], true) && !str_contains($file->getPathname(), '/tests/')) {
        $shipped .= (string) file_get_contents($file->getPathname());
    }
}

$check('[FV6] a write that carries values is refused, a PATCH keeps only the categories it leaves out, the old list of removed values is nowhere', [
    str_contains($api, "return ['values'];"),
    str_contains($api, "return [\n            'categories',\n        ];"),
    str_contains($shipped . $api, 'deleted_value_ids'),
], [true, true, false]);

// [FV7]
echo "FV7 the words\n";
$code = $english['COM_ALFA_ITEMFIELDVALUES_CODE_DESC'] ?? '';
$check('[FV7] ★ the code: what it is for, where it is used, what an empty one means, with no example', [
    str_contains($code, 'other programs use, those that work with the shop through its REST API or an extension'),
    str_contains($code, 'in a product\'s options, variants and specifications'),
    str_contains($code, 'a value they send with a code this field already has changes that value instead of adding another'),
    str_contains($code, 'The shop\'s pages never show it.'),
    str_contains($code, 'It may stay empty: the value works the same in the shop, and those programs name it by its ID.'),
    preg_match('/for example|e\.g\.|such as|ERP/i', $code),
], [true, true, true, true, true, 0]);
$check('[FV7] the name and the tab\'s help in plain words; the old editor\'s sentences gone; no long dash', [
    str_contains($english['COM_ALFA_ITEMFIELDVALUES_NAME_DESC'] ?? '', 'A new value needs a name in one language at least'),
    str_contains($english['COM_ALFA_ITEMFIELD_VALUES_HELP'] ?? '', 'Add a value with the plus button, change the order with the arrows, remove a value with the minus button'),
    array_values(array_intersect(['COM_ALFA_ITEMFIELD_VALUES_ADD', 'COM_ALFA_ITEMFIELDVALUE_PLUGIN_SETTINGS', 'COM_ALFA_ITEMFIELDVALUE_SAVE_FOR_PLUGIN_SETTINGS'], array_keys($english))),
    array_keys(array_filter(array_intersect_key($english, array_flip(['COM_ALFA_ITEMFIELDVALUES_CODE_DESC', 'COM_ALFA_ITEMFIELDVALUES_NAME_DESC', 'COM_ALFA_ITEMFIELD_VALUES_HELP'])), static fn (string $text): bool => preg_match('/\x{2014}|--|\x{00B7}/u', $text) === 1)),
], [true, true, [], []]);

echo "\nfield values subform: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
