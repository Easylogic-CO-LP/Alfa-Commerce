<?php

/**
 * A PRODUCT'S SECTIONS TAB, AS THE OWNER RULED ON 9 DEC: JOOMLA'S VERTICAL FORM, AND THE SECTION SCREEN'S VARIABLES
 * UNDER EACH ROW'S EDITOR.
 *
 * The tab drew its rows in the product form's horizontal layout: each label in a column to the left, the editor
 * squeezed beside it. It is drawn now as the General tab draws the description, in Joomla's own vertical form.
 *
 * Each row's editor gets the page section screen's Variables panel under it, the same field and layout, closed in
 * Joomla's details until opened.
 *
 *   [ST1] ★ the Sections tab draws its fieldset inside Joomla's form-vertical, as the General tab draws the description,
 *         and no stylesheet of the component lays a row's fields out again beside their labels.
 *   [ST2] ★ one picker: each row holds the section screen's Variables field (sectionvariables, scope product, the row's
 *         editor, posting nothing, shown with the editor) right after its editor, in the rows' subform that hands it
 *         the product's categories; only the layout pagesection.variables draws a Variables panel.
 *   [ST3] ★ a row's panel lists only what applies to this product: each row and the template of a new row get the
 *         product's categories as its form holds them (its main one and its others); the fields offered are those of
 *         every category and of these categories and the ones above them, never of a category below or elsewhere; with
 *         the product details and the methods; drawn closed in Joomla's details, in the box the details folds, with the
 *         product's words and no Start from; the product form's refresh (the task item.sectionvariables) answers the
 *         same for other categories, and the script posts the product's categories to it when they change.
 *   [ST4] ★ a click puts the variable in that row's editor, in its open language tab, the page's script run in node on
 *         the tab's markup with Joomla's editor actions played: in the rows as drawn, in a row added with +, in a row
 *         dragged after another, and on a section's screen in its own editor still.
 *
 * Joomla's administrator application, with a database that holds the fields of the test and nothing else, and node for
 * the script's half (tests/item/section-variables-browser.js). Where node is not installed, ST1 to ST3 run and count and
 * each check of ST4 is said skipped, with the reason, never passed. Nothing is written.
 *
 *   php tests/item/product-sections-tab-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/product-sections-tab-suite.php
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
$adminTmpl = $installed ? $component . '/tmpl' : $component . '/administrator/tmpl';
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$adminLayouts = $installed ? $component . '/layouts' : $component . '/administrator/layouts';
$formsDir = $installed ? $component . '/forms' : $component . '/administrator/forms';
$adminLanguage = $installed ? null : $component . '/administrator/languages/en-GB/com_alfa.ini';
$media = $installed ? $docroot . '/media/com_alfa' : $component . '/media';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (realpath($docroot . '/administrator/components/com_alfa/layouts') !== realpath($adminLayouts)) {
    fwrite(STDERR, "The docroot's administrator/components/com_alfa is not this copy: Joomla would draw its layouts, not these. Link it to this copy's administrator folder, or run the installed copy.\n");
    exit(2);
}

// The script's half runs the panel's own script in node; without it ST4 is skipped, check by check.
$node = trim((string) shell_exec('command -v node 2>/dev/null'));

$pass = 0;
$fail = 0;
$skipped = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};
/** A check this machine cannot run, said with its reason: never a pass. */
$skip = static function (string $label, string $reason) use (&$skipped): void {
    $skipped++;
    echo "  skip  {$label}: {$reason}\n";
};

/**
 * A tab of the product form as the template writes it, from its addTab to its endTab, with its markup's elements in
 * order: each opening and closing div with its classes, and each fieldset it renders.
 *
 * @return list<string>
 */
$tab = static function (string $template, string $name): array {
    $start = strpos($template, "'uitab.addTab', 'myTab', '" . $name . "'");

    if ($start === false) {
        return [];
    }

    $end = strpos($template, "'uitab.endTab'", $start);
    $body = substr($template, $start, ($end === false ? \strlen($template) : $end) - $start);
    preg_match_all('/<div class="([^"]*)"|<\/div>|renderFieldset\(\'(\w+)\'\)/', (string) preg_replace('/<\?php\s*\/\/.*?\?>/s', '', $body), $found, PREG_SET_ORDER);

    return array_map(static fn (array $match): string => ($match[2] ?? '') !== '' ? 'fieldset ' . $match[2] : ($match[0] === '</div>' ? '/div' : 'div ' . $match[1]), $found);
};

/** The divs a fieldset is drawn inside, outermost first. */
$around = static function (array $elements, string $fieldset): array {
    $open = [];

    foreach ($elements as $element) {
        if ($element === 'fieldset ' . $fieldset) {
            return $open;
        }

        if ($element === '/div') {
            array_pop($open);
        } elseif (str_starts_with($element, 'div ')) {
            $open[] = substr($element, 4);
        }
    }

    return ['not drawn'];
};

// ST1
echo "ST1 the Sections tab in Joomla's vertical form\n";
$template = (string) file_get_contents($adminTmpl . '/item/edit.php');
$general = $around($tab($template, 'general'), 'general');
$sections = $around($tab($template, 'sections'), 'sections');
$check('[ST1] the General tab draws the description inside form-vertical, the layout the Sections tab follows', \in_array('form-vertical', $general, true), true);
$check('[ST1] ★ the Sections tab draws its fieldset inside Joomla\'s form-vertical', \in_array('form-vertical', $sections, true), true);

// A component stylesheet that sets a row's fields back beside their labels would undo it.
$sideways = [];

foreach (glob($media . '/css/admin/*.css') ?: [] as $file) {
    if (str_contains(basename($file), '.min.')) {
        continue;
    }

    preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file)), $rules, PREG_SET_ORDER);

    foreach ($rules as [, $selector, $body]) {
        if (preg_match('/form-vertical|#fieldset-sections|subform-repeatable-group(?!.*(?:prices|order-items))/', $selector) === 1 && preg_match('/flex-direction\s*:\s*row|float\s*:\s*left/', $body) === 1) {
            $sideways[] = basename($file) . ' ' . trim($selector);
        }
    }
}

$check('[ST1] no stylesheet of the component lays a row\'s fields out beside their labels again', $sideways, []);

// The administrator application for ST2 to ST4, with a database that holds only the fields of the test.
final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'product_sections_suite';
    public $password = '';
    public $db = 'product_sections_suite';
    public $dbprefix = 'x_';
    public $secret = 'product-sections-suite';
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
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=item&layout=edit&id=5';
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

/**
 * A shop's database that holds the published fields of the test and their categories, and nothing else: the fields'
 * statement is answered as MySQL would answer it, by the categories its condition names; every other read answers no
 * rows.
 */
final class ProductSectionsSuiteDatabase extends \Joomla\Database\Mysqli\MysqliDriver
{
    /** @var list<array{id: int, name: string, categories: list<int>}> */
    public array $fields = [];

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

    public function getTableList()
    {
        return [];
    }

    public function loadObjectList($key = '', $class = \stdClass::class)
    {
        $sql = (string) $this->sql;

        if (!str_contains($sql, '#__alfa_item_fields') || !str_contains($sql, 'informational')) {
            return [];
        }

        // A field of no category applies to all; else one of its categories must be among those the condition names.
        $asked = preg_match('/`sc2`\.`category_id` IN \(([\d,]+)\)/', $sql, $found) === 1 ? array_map('intval', explode(',', $found[1])) : null;

        return array_values(array_map(
            static fn (array $field): object => (object) ['id' => $field['id'], 'informational' => 0, 'name' => $field['name']],
            array_filter($this->fields, static fn (array $field): bool => $asked === null || $field['categories'] === [] || array_intersect($field['categories'], $asked) !== []),
        ));
    }

    public function loadResult()
    {
        return null;
    }

    public function loadColumn($offset = 0)
    {
        return [];
    }

    public function loadAssocList($key = null, $column = null)
    {
        return [];
    }

    public function loadObject($class = \stdClass::class)
    {
        return null;
    }

    public function loadAssoc()
    {
        return null;
    }

    public function execute()
    {
        return true;
    }
}

$database = new ProductSectionsSuiteDatabase();
// The categories' tree: Clothes 3 > Knitwear 7 > Chunky 8; Furniture 30; Lighting 40. The fields and where they apply.
$database->fields = [
    ['id' => 1, 'name' => 'Material', 'categories' => []],
    ['id' => 2, 'name' => 'Fit', 'categories' => [3]],
    ['id' => 3, 'name' => 'Knit gauge', 'categories' => [7]],
    ['id' => 4, 'name' => 'Chunky weave', 'categories' => [8]],
    ['id' => 5, 'name' => 'Seat height', 'categories' => [30]],
    ['id' => 6, 'name' => 'Lamp power', 'categories' => [40]],
];
$container = \Joomla\CMS\Factory::getContainer();
$resources = new ReflectionProperty(\Joomla\DI\Container::class, 'resources');
$resources->setValue($container, [\Joomla\Database\DatabaseInterface::class => new \Joomla\DI\ContainerResource(
    $container,
    $database,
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
$language->load('com_alfa', JPATH_ADMINISTRATOR);

if ($adminLanguage !== null) {
    $strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
    $strings->setValue($language, array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($adminLanguage, false, INI_SCANNER_RAW) ?: []) + $strings->getValue($language));
}

$app->loadDocument();
// The template the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);
Components::set(['com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
(new ReflectionProperty(\Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords::class, 'parents'))
    ->setValue(null, [3 => 0, 7 => 3, 8 => 7, 30 => 0, 40 => 0]);

// ST2
echo "ST2 one picker: the section screen's Variables field in each row\n";
$itemXml = simplexml_load_file($formsDir . '/item.xml');
$sectionsField = $itemXml->xpath('//fieldset[@name="sections"]/field[@name="sections"]')[0];
$rowNames = array_map(static fn (\SimpleXMLElement $field): string => (string) $field['name'], $sectionsField->xpath('form/field'));
$rowField = static fn (string $name): ?\SimpleXMLElement => $sectionsField->xpath('form/field[@name="' . $name . '"]')[0] ?? null;
$variables = $rowField('variables');
$check('[ST2] ★ the rows are the product\'s sections subform (itemsections), Joomla\'s repeatable layout', [(string) $sectionsField['type'], (string) $sectionsField['layout']], ['itemsections', 'joomla.form.field.subform.repeatable']);
$check('[ST2] ★ the Variables field comes right after the row\'s editor', \array_slice($rowNames, array_search('body', $rowNames, true), 2), ['body', 'variables']);
$check('[ST2] ★ it is the section screen\'s field, scoped to the product, putting into the row\'s editor, posting nothing, shown with the editor', $variables === null ? null : [
    (string) $variables['type'], (string) $variables['scope'], (string) $variables['editor_field'], (string) $variables['filter'], (string) $variables['showon'],
], ['sectionvariables', 'product', 'body', 'unset', (string) $rowField('body')['showon']]);
$sectionXml = simplexml_load_file($formsDir . '/pagesection.xml');
$check('[ST2] the page section screen\'s panel is that same field type', (string) ($sectionXml->xpath('//field[@name="variables"]')[0]['type'] ?? ''), 'sectionvariables');
$panels = [];

foreach ([$adminLayouts, $adminTmpl, $adminSrc] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), '.php') && str_contains((string) file_get_contents($file->getPathname()), 'data-section-variables')) {
            $panels[] = substr($file->getPathname(), \strlen($folder) + 1);
        }
    }
}

$check('[ST2] ★ only the layout pagesection.variables draws a Variables panel', $panels, ['pagesection/variables.php']);

// ST3
echo "ST3 a row's panel lists only what applies to this product\n";
use Joomla\CMS\Form\Form;

$form = new Form('com_alfa.item.suite', ['control' => 'jform']);
$form->loadFile($formsDir . '/item.xml');
$form->bind(['id' => 5, 'id_category_default' => 7, 'categories' => [7, 30], 'sections' => [
    ['id' => 11, 'page_section_id' => 0, 'placement' => 'sections', 'title' => [], 'body' => []],
    ['id' => 12, 'page_section_id' => 0, 'placement' => 'sections', 'title' => [], 'body' => []],
]]);
$subform = $form->getField('sections');
$template = $subform instanceof \Joomla\CMS\Form\Field\SubformField ? $subform->loadSubForm() : null;
$rows = $template !== null ? (new ReflectionMethod($subform, 'loadSubFormData'))->invoke($subform, $template) : [];
$check('[ST3] ★ each row and the template of a new row get the product\'s categories, its main one first, each once', array_map(
    static fn (Form $row): string => (string) $row->getFieldAttribute('variables', 'categories'),
    array_merge([$template], $rows),
), ['7,30', '7,30', '7,30']);

$drawn = (string) $rows[1]->getField('variables')->input;
$dom = new DOMDocument();
libxml_use_internal_errors(true);
$dom->loadHTML('<?xml encoding="utf-8"?><div id="suite-root">' . $drawn . '</div>');
$xpath = new DOMXPath($dom);
$panel = $xpath->query('//*[@data-section-variables]')->item(0);
$texts = static fn (string $query): array => array_map(static fn (DOMNode $node): string => trim($node->textContent), iterator_to_array($xpath->query($query)));
$check('[ST3] ★ the fields offered: every category\'s, those of Knitwear and Furniture and of Clothes above them; not Chunky below, not Lighting', $texts('//*[@data-section-fields]//button[contains(@class, "alfa-variable-main")]'), ['Material', 'Fit', 'Knit gauge', 'Seat height']);
$check('[ST3] with the product details and the methods, as on a section\'s screen', [
    \count($xpath->query('//*[@data-variable-search][contains(@data-variable-search, "{aproduct ")]')) > 5,
    \count($xpath->query('//button[contains(@data-joomla-editor-button-options, "{apayment}")]')),
    \count($xpath->query('//button[contains(@data-joomla-editor-button-options, "{ashipping}")]')),
], [true, 1, 1]);
$details = $xpath->query('/html/body/div/details')->item(0);
$details = $details instanceof DOMElement ? $details : null;
$panel = $panel instanceof DOMElement ? $panel : null;
$fold = $panel?->parentNode;
$check('[ST3] ★ drawn closed in Joomla\'s details, the panel inside the box the details folds, its summary Variables', [
    $details !== null && !$details->hasAttribute('open'),
    $details !== null && $fold instanceof DOMElement && $fold->getAttribute('class') === 'alfa-section-variables-fold' && $fold->parentNode === $details,
    trim((string) $xpath->query('/html/body/div/details/summary')->item(0)?->textContent),
], [true, true, 'Variables']);
$check('[ST3] in the product\'s words, scoped to the product, its refresh the product form\'s; no Start from, no id a new row would copy', [
    $panel?->getAttribute('data-section-variables'),
    str_contains($drawn, 'in this row\'s text') && str_contains($drawn, 'The fields of this product\'s categories'),
    str_contains((string) $panel?->getAttribute('data-refresh'), 'task=item.sectionvariables'),
    $xpath->query('//*[contains(@class, "alfa-section-start")]')->length,
    $xpath->query('//*[@id]')->length,
], ['product', true, true, 0, 1]);

$refreshed = \Alfa\Component\Alfa\Administrator\Field\SectionvariablesField::productFieldsData(categories: [30]);
$check('[ST3] ★ the product form\'s refresh: another category answers its own fields, with the product\'s words', [array_column($refreshed['fields'], 'name'), $refreshed['note']], [['Material', 'Seat height'], 'COM_ALFA_ITEM_SECTION_VARIABLES_FIELDS_SCOPED']);
$controller = (string) file_get_contents($adminSrc . '/Controller/ItemController.php');
$script = (string) file_get_contents($media . '/js/admin/section-variables.js');
$check('[ST3] the task asks the token and the right to edit products, and draws the fields through productFieldsData(); the script posts the main category and the others to it when they change', [
    preg_match('/function sectionVariables\(\): void\s*\{\s*\$this->requireToken\(\'post\', postOnly: true\);\s*\$this->requirePermission\(AlfaHelper::can\(section: \'items\', action: \'edit\'\)/', $controller),
    str_contains($controller, 'SectionvariablesField::productFieldsData('),
    str_contains($script, "const PRODUCT_WATCHED = ['jform[categories][]', 'jform[id_category_default]'];"),
], [1, true, true]);

// ST4
echo "ST4 a click puts the variable in that row's editor, in its open language tab\n";
$languages = ['en_gb', 'el_gr'];
$row = static function (string $group, string $panelHtml) use ($languages): string {
    $editor = 'jform_sections__' . $group . '__body';
    $tabs = '';

    foreach ($languages as $index => $code) {
        $tabs .= '<joomla-tab-element id="mlEditor_' . $editor . '_' . $code . '"' . ($index === 0 ? ' active=""' : '') . '>'
            . '<textarea id="' . $editor . '_' . $code . '" name="jform[sections][' . $group . '][body][' . $code . ']"></textarea></joomla-tab-element>';
    }

    return '<div class="subform-repeatable-group" data-base-name="sections" data-group="' . $group . '">'
        . '<input type="hidden" name="jform[sections][' . $group . '][id]" id="jform_sections__' . $group . '__id" value="0">'
        . '<joomla-tab id="mlEditor_' . $editor . '">' . $tabs . '</joomla-tab>' . $panelHtml . '</div>';
};
$rowPanel = static fn (Form $rowForm): string => (string) $rowForm->getField('variables')->input;
$page = '<form id="item-form"><joomla-field-subform>' . $row('sections0', $rowPanel($rows[0])) . $row('sections1', $rowPanel($rows[1]))
    . '<template class="subform-repeatable-template-section">' . $row('sectionsX', $rowPanel($template)) . '</template></joomla-field-subform></form>';

// The section screen's panel, with its editor's two languages, as its form draws them.
$sectionForm = new Form('com_alfa.pagesection.suite', ['control' => 'jform']);
$sectionForm->loadFile($formsDir . '/pagesection.xml');
$sectionForm->bind(['id' => 9, 'categories' => [7]]);
$sectionPage = '<form id="pagesection-form"><joomla-tab id="mlEditor_jform_body">'
    . '<joomla-tab-element id="mlEditor_jform_body_en_gb" active=""><textarea id="jform_body_en_gb" name="jform[body_en_gb]"></textarea></joomla-tab-element>'
    . '<joomla-tab-element id="mlEditor_jform_body_el_gr"><textarea id="jform_body_el_gr" name="jform[body_el_gr]"></textarea></joomla-tab-element></joomla-tab>'
    . (string) $sectionForm->getField('variables')->input . '</form>';

$tree = static function (string $html): array {
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
    $walk = static function (DOMElement $element) use (&$walk): array {
        $node = ['tag' => strtolower($element->tagName), 'attrs' => [], 'children' => []];

        foreach ($element->attributes as $attribute) {
            $node['attrs'][] = [$attribute->name, $attribute->value];
        }

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $node['children'][] = $walk($child);
            }
        }

        return $node;
    };

    return $walk($dom->getElementsByTagName('body')->item(0));
};
$editorsOf = static fn (array $groups): array => array_merge(...array_map(static fn (string $group): array => array_map(static fn (string $code): string => 'jform_sections__' . $group . '__body_' . $code, $languages), $groups));
$firstToken = static function (string $html): string {
    preg_match('/alfa-variable-main"\s+data-joomla-editor-button-action="insert" data-joomla-editor-button-options="([^"]*)"/', $html, $found);

    return (string) (json_decode(html_entity_decode($found[1] ?? '', ENT_QUOTES), true)['content'] ?? '');
};
$token = $firstToken($rowPanel($rows[0]));
$cases = [
    ['id' => 'rows', 'tree' => $tree($page), 'editors' => $editorsOf(['sections0', 'sections1']), 'steps' => [
        ['do' => 'click', 'group' => 'sections1'],
        ['do' => 'tab', 'editor' => 'jform_sections__sections0__body_el_gr'],
        ['do' => 'click', 'group' => 'sections0'],
    ]],
    ['id' => 'added', 'tree' => $tree($page), 'editors' => $editorsOf(['sections0', 'sections1']), 'steps' => [
        ['do' => 'add', 'group' => 'sections2'],
        ['do' => 'tab', 'editor' => 'jform_sections__sections2__body__el_gr'],
        ['do' => 'click', 'group' => 'sections2'],
        ['do' => 'click', 'group' => 'sections1'],
    ]],
    ['id' => 'dragged', 'tree' => $tree($page), 'editors' => $editorsOf(['sections0', 'sections1']), 'steps' => [
        ['do' => 'add', 'group' => 'sections2'],
        ['do' => 'move', 'group' => 'sections0', 'after' => 'sections2'],
        ['do' => 'tab', 'editor' => 'jform_sections__sections0__body_el_gr'],
        ['do' => 'click', 'group' => 'sections0'],
        ['do' => 'click', 'group' => 'sections2'],
    ]],
    ['id' => 'section', 'tree' => $tree($sectionPage), 'editors' => ['jform_body_en_gb', 'jform_body_el_gr'], 'steps' => [
        ['do' => 'click', 'group' => ''],
        ['do' => 'tab', 'editor' => 'jform_body_el_gr'],
        ['do' => 'click', 'group' => ''],
    ]],
];
$labels = [
    'rows' => '[ST4] ★ in the rows as drawn: each row\'s variable goes into its own editor, in the language tab open in that row',
    'added' => '[ST4] ★ in a row added with +: its own editor under its new name, in its open tab; the row before it keeps its own',
    'dragged' => '[ST4] ★ after a drag: the moved row\'s variable goes into the moved row\'s editor, the added row\'s into its own',
    'section' => '[ST4] on a section\'s screen the panel still puts into the section\'s editor, in its open tab',
];

if ($node === '') {
    foreach ($labels as $label) {
        $skip($label, 'node is not installed here, and the script runs in it');
    }
} else {
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open([$node, __DIR__ . '/section-variables-browser.js'], $descriptors, $pipes);
    fwrite($pipes[0], (string) json_encode(['script' => $media . '/js/admin/section-variables.js', 'cases' => $cases]));
    fclose($pipes[0]);
    $answer = json_decode((string) stream_get_contents($pipes[1]), true);
    $errors = (string) stream_get_contents($pipes[2]);
    proc_close($process);
    $put = array_column(\is_array($answer) ? $answer : [], 'put', 'id');

    if ($errors !== '') {
        echo "        node: " . trim($errors) . "\n";
    }

    $check($labels['rows'], $put['rows'] ?? null, [
        ['jform_sections__sections1__body_en_gb', $token],
        ['jform_sections__sections0__body_el_gr', $token],
    ]);
    $check($labels['added'], $put['added'] ?? null, [
        ['jform_sections__sections2__body__el_gr', $token],
        ['jform_sections__sections1__body_en_gb', $token],
    ]);
    $check($labels['dragged'], $put['dragged'] ?? null, [
        ['jform_sections__sections0__body_el_gr', $token],
        ['jform_sections__sections2__body__en_gb', $token],
    ]);
    $check($labels['section'], $put['section'] ?? null, [
        ['jform_body_en_gb', $firstToken($sectionPage)],
        ['jform_body_el_gr', $firstToken($sectionPage)],
    ]);
}

echo "\nproduct sections tab: {$pass} passed, {$fail} failed, {$skipped} skipped\n";
exit($fail === 0 ? 0 : 1);
