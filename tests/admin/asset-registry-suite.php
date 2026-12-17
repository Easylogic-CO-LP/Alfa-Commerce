<?php

/**
 * A LAYOUT OR FIELD OF OURS DRAWS ON ANY PAGE, NOT ONLY ON THE COMPONENT'S OWN.
 *
 * Joomla reads a component's asset registry (media/com_alfa/joomla.asset.json) only on that component's own pages. A
 * layout or field of ours that asks for one of its assets (useScript('com_alfa.admin.refusal')) on any other page (a
 * plugin's or a module's options form using an account picker, a site page, a command line render, a suite) died with
 * "There is no com_alfa.admin.refusal asset of a script type in the registry". Each now reads the registry itself
 * before it asks.
 *
 *   [AR1] ★ every layout, field and helper of ours outside the component's own views that asks for a com_alfa asset by
 *         its name reads com_alfa's registry first, in the same function (or through one of its file that does).
 *   [AR2] ★ each layout draws on a page of another component: no unknown asset, its assets in use.
 *   [AR3] ★ each field draws there too, named by the type its forms give it; and each type names a class file of
 *         exactly that name, as Joomla finds the class on a server's case-sensitive disk.
 *   [AR4] the helpers the layouts draw through (the popup, the chart) likewise.
 *
 * Joomla's administrator application on a page that is not the component's, with the asset registry Joomla starts
 * every page with; com_alfa's registry file is this copy's, read only when asked. The site's database is a stand-in that
 * holds nothing, so a field that lists records draws with none.
 *
 *   php tests/admin/asset-registry-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/asset-registry-suite.php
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
$adminLayouts = $installed ? $component . '/layouts' : $component . '/administrator/layouts';
$siteLayouts = $installed ? $docroot . '/components/com_alfa/layouts' : $component . '/site/layouts';
$registryFile = $installed ? $docroot . '/media/com_alfa/joomla.asset.json' : $component . '/media/joomla.asset.json';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($adminSrc . '/Helper/AlfaHelper.php') || !is_file($registryFile)) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

// The site's configuration as this run names it: a database no one listens on, so nothing reaches one.
final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'asset_registry_suite';
    public $password = '';
    public $db = 'asset_registry_suite';
    public $dbprefix = 'x_';
    public $secret = 'asset-registry-suite';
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

// A web request for a page of another component.
$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_content';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Helper\ChartHelper;
use Alfa\Component\Alfa\Administrator\Helper\Dialogs;
use Alfa\Component\Alfa\Site\Model\UrlListModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\WebAsset\Exception\UnknownAssetException;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\CMS\WebAsset\WebAssetRegistry;

/**
 * Joomla's asset registry as a page starts with it: Joomla's own files; com_alfa's read from this copy, and only when
 * something asks for it, as Joomla reads media/com_alfa/joomla.asset.json.
 */
final class AssetRegistrySuiteRegistry extends WebAssetRegistry
{
    /** @var list<string> */
    public array $asked = [];

    public function __construct(private readonly string $componentFile)
    {
        parent::__construct();
        $this->addRegistryFile('media/vendor/joomla.asset.json')
            ->addRegistryFile('media/system/joomla.asset.json')
            ->addRegistryFile('media/legacy/joomla.asset.json');
    }

    public function addExtensionRegistryFile(string $name): WebAssetRegistry
    {
        $this->asked[] = $name;

        return $name === 'com_alfa' ? $this->addRegistryFile($this->componentFile) : parent::addExtensionRegistryFile($name);
    }
}

/**
 * A site's database that holds nothing: every read answers no rows, every write is taken. A field lists its records,
 * finds none, and draws.
 */
final class AssetRegistrySuiteDatabase extends \Joomla\Database\Mysqli\MysqliDriver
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
        return new AssetRegistrySuiteStatement();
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
final class AssetRegistrySuiteStatement implements \Joomla\Database\StatementInterface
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
    new AssetRegistrySuiteDatabase(['host' => '127.0.0.1:1', 'user' => 'none', 'password' => '', 'database' => 'none', 'prefix' => 'x_']),
    \Joomla\DI\ContainerResource::SHARE | \Joomla\DI\ContainerResource::PROTECT,
)] + $resources->getValue($container));
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->loadDocument();

// The administrator's layouts ask the application for its template, which Joomla reads from the database: an installed
// one is pinned, as the suites that draw the administrator's layouts do.
// The template the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

// The copy's registry file, as a path from the site's root (Joomla reads registry files below it).
$relative = str_repeat('../', substr_count(rtrim(JPATH_ROOT, '/'), '/')) . ltrim((string) realpath($registryFile), '/');
$names = array_map(static fn (array $asset): array => [(string) $asset['name'], (string) $asset['type']], json_decode((string) file_get_contents($registryFile), true)['assets'] ?? []);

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

/**
 * Draw something on a fresh page of another component: whether an asset was unknown, and the com_alfa assets in use.
 *
 * @return array{unknown: string|null, used: list<string>}
 */
$drawn = static function (callable $draw) use ($app, $relative, $names): array {
    $registry = new AssetRegistrySuiteRegistry($relative);
    $assets = new WebAssetManager($registry);
    $app->getDocument()->setWebAssetManager($assets);
    $unknown = null;
    $level = ob_get_level();
    ob_start();
    set_error_handler(static fn (): bool => true);

    try {
        $draw();
    } catch (UnknownAssetException $e) {
        $unknown = $e->getMessage();
    } catch (Throwable) {
        // A stand-in's data runs out after the assets are asked for: what is drawn is not what is weighed here.
    } finally {
        restore_error_handler();

        // A layout that throws inside another leaves its own buffer open.
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }

    $used = [];

    foreach ($names as [$name, $type]) {
        if (str_starts_with($name, 'com_alfa.') && $registry->exists($type, $name) && $assets->isAssetActive($type, $name)) {
            $used[] = $name;
        }
    }

    $used = array_values(array_unique($used));
    sort($used);

    return ['unknown' => $unknown, 'used' => $used];
};
$layout = static fn (string $id, string $base, mixed $data): callable => static fn () => (new FileLayout($id, $base))->render($data);
$field = static function (string $xml, ?callable $prime = null): callable {
    return static function () use ($xml, $prime): void {
        $form = new Form('asset-registry-suite-' . md5($xml));
        $form->load('<form><fieldset name="main" addfieldprefix="Alfa\\Component\\Alfa\\Administrator\\Field">' . $xml . '</fieldset></form>');
        $drawn = $form->getField((string) simplexml_load_string($xml)['name']);

        if ($drawn !== false && $prime !== null) {
            $prime($drawn);
        }

        echo $drawn === false ? '' : $drawn->input;
    };
};
// A site with English published, as a field that draws one tab per content language reads it.
$english = static function (object $drawn): void {
    (new ReflectionProperty($drawn, 'languagesCache'))->setValue($drawn, ['en-GB' => (object) ['lang_code' => 'en-GB', 'title' => 'English', 'title_native' => 'English', 'sef' => 'en']]);
};

echo "A layout or field of ours draws on any page\n" . str_repeat('=', 70) . "\n";
$check('the page is another component\'s: com_alfa\'s assets are unknown to it until asked', $drawn(static fn () => null), ['unknown' => null, 'used' => []]);

// ── AR2 ─────────────────────────────────────────────────────────────────────
echo "AR2 the layouts\n";
$money = new class () {
    public function getCurrency(): object
    {
        return new class () {
            public function getDecimalPlaces(): int
            {
                return 2;
            }
        };
    }

    public function getAmount(): float
    {
        return 12.5;
    }

    public function format(): string
    {
        return '12.50 €';
    }
};
$layouts = [
    'action.buttons' => [$adminLayouts, ['buttons' => [['label' => 'Close']]], ['com_alfa.action-page']],
    'actions.action_credit_refund_partial' => [$adminLayouts, ['payment' => (object) ['id' => 1], 'remainder' => $money], ['com_alfa.credit-refund-partial']],
    'actions.action_ledger_fact' => [$adminLayouts, ['kind' => 'refund', 'currency' => $money->getCurrency(), 'submit' => 'Save', 'cap' => $money], ['com_alfa.ledger-fact-form']],
    'discount.reach' => [$adminLayouts, ['id' => 3, 'url' => 'index.php', 'token' => 'x'], ['com_alfa.admin.discount-reach']],
    'form.field.accounts' => [$adminLayouts, [
        'name' => 'jform[users][]', 'id' => 'jform_users', 'value' => [], 'options' => [], 'multiple' => true, 'readonly' => false, 'required' => false,
        'class' => '', 'minTermLength' => 2, 'hint' => '', 'searchHint' => 'Type a name', 'size' => 0, 'autofocus' => false, 'onchange' => '',
        'dataAttribute' => '', 'disabled' => false, 'url' => 'index.php?option=com_alfa&task=users.search&format=json',
    ], ['com_alfa.admin.refusal']],
    'form.field.relatedproducts' => [$adminLayouts, ['variantUrl' => 'index.php'], ['com_alfa.admin.related-products']],
    'mediazone.grid' => [$adminLayouts, ['media' => [], 'name' => 'jform[media]', 'id' => 'jform_media', 'origin' => 'item', 'originId' => 1], ['com_alfa.dialogs', 'com_alfa.mediazone', 'com_alfa.sortable']],
    'places.picker' => [$adminLayouts, ['name' => 'jform[parent]', 'id' => 'jform_parent', 'value' => '', 'options' => [], 'url' => 'index.php', 'hint' => ''], ['com_alfa.admin.refusal']],
    'seo.preview' => [$adminLayouts, (object) ['title' => 'A product'], ['com_alfa.seo-preview']],
    'tasks.progress' => [$adminLayouts, ['job' => ['id' => 4, 'name' => 'job', 'state' => 'running']], ['com_alfa.admin.task-progress']],
    'common.tabs' => [$siteLayouts, ['sections' => [['id' => 'one', 'title' => 'One', 'body' => 'x']]], ['com_alfa.site.tabs']],
];

foreach ($layouts as $id => [$base, $data, $wanted]) {
    $result = $drawn($layout($id, $base, $data));
    $check("[AR2] ★ {$id}: no unknown asset, " . implode(', ', $wanted) . ' in use', [$result['unknown'], array_values(array_intersect($wanted, $result['used']))], [null, $wanted]);
}

// The listing's filter form, as a module's listing draws it: its form with the enhanced search.
$filters = new Form('asset-registry-suite-filters');
$filters->load('<form><fields name="filter"><field name="search" type="text" data-search-enhance="1"/></fields></form>');
$list = new class () extends UrlListModel {
    public function __construct()
    {
    }

    public function getAddress(): string
    {
        return '/index.php?option=com_alfa&view=items';
    }
};
$view = new class ($filters, $app->getDocument(), $list) {
    public function __construct(public Form $filterForm, public object $document, private readonly UrlListModel $list)
    {
    }

    public function getModel(): UrlListModel
    {
        return $this->list;
    }

    public function __call(string $name, array $arguments): mixed
    {
        return null;
    }
};
$result = $drawn($layout('list.filter_form', $siteLayouts, ['view' => $view]));
$check('[AR2] ★ list.filter_form: no unknown asset, com_alfa.list, com_alfa.search in use', [$result['unknown'], array_values(array_intersect(['com_alfa.list', 'com_alfa.search'], $result['used']))], [null, ['com_alfa.list', 'com_alfa.search']]);

// ── AR3 ─────────────────────────────────────────────────────────────────────
echo "AR3 the fields\n";
// Each type as the forms write it. Joomla makes the class name from the type (CartruleGroups gives
// CartruleGroupsField) and loads the file of that name: a type in other letters finds the file on a Mac's disk, which
// ignores case, and nothing on a server's, where Joomla draws a text field in its place, with no asset.
$fields = [
    'sectiontrial' => ['<field name="trial" type="sectiontrial"/>', ['com_alfa.section-trial'], null],
    'sectionvariables' => ['<field name="variables" type="sectionvariables"/>', ['com_alfa.section-variables'], null],
    'CartruleGroups' => ['<field name="groups" type="CartruleGroups"/>', ['com_alfa.admin', 'com_alfa.admin.refusal', 'com_alfa.cartrule.conditions'], null],
    'DocumentLayout' => ['<field name="layout" type="DocumentLayout"/>', ['com_alfa.admin-field-typehaschanged', 'com_alfa.core-loader'], null],
    'OrderStatusEmailLayout' => ['<field name="email_layout" type="OrderStatusEmailLayout"/>', ['com_alfa.admin-field-typehaschanged', 'com_alfa.core-loader'], null],
    'type' => ['<field name="type" type="type" plugin_type="payments" list_value="name" list_text="name"/>', ['com_alfa.admin-field-typehaschanged', 'com_alfa.core-loader'], null],
    'alfaprices' => ['<field name="prices" type="alfaprices"/>', ['com_alfa.prices'], null],
    'EmailPositions' => ['<field name="positions" type="EmailPositions"/>', ['com_alfa.email-positions'], null],
];
$fieldFiles = scandir($adminSrc . '/Field') ?: [];
$check(
    '[AR3] ★ each type names a class file of exactly that name (' . \count($fields) . ' types)',
    array_values(array_filter(array_keys($fields), static fn (string $type): bool => !\in_array(ucfirst($type) . 'Field.php', $fieldFiles, true))),
    [],
);

foreach ($fields as $type => [$xml, $wanted, $prime]) {
    $result = $drawn($field($xml, $prime));
    $check("[AR3] ★ {$type}: no unknown asset, " . implode(', ', $wanted) . ' in use', [$result['unknown'], array_values(array_intersect($wanted, $result['used']))], [null, $wanted]);
}

// The document positions field draws its tabs from the positions the series' layout names, which it finds by drawing
// the layout from the site's installed component; a layout that names none gets a notice, which needs no asset. Its
// asset step, as the tabs ask for it:
$positions = new \Alfa\Component\Alfa\Administrator\Field\DocumentPositionsField();
$english($positions);
$result = $drawn(static fn () => (new ReflectionMethod($positions, 'ensureAssetsLoaded'))->invoke($positions));
$check('[AR3] ★ documentpositions\' tabs: no unknown asset, com_alfa.email-positions in use', [$result['unknown'], array_values(array_intersect(['com_alfa.email-positions'], $result['used']))], [null, ['com_alfa.email-positions']]);

// ── AR4 ─────────────────────────────────────────────────────────────────────
echo "AR4 the helpers the layouts draw through\n";
$result = $drawn(static fn () => Dialogs::load());
$check('[AR4] the popup (Dialogs::load()): no unknown asset, com_alfa.dialogs in use', [$result['unknown'], array_values(array_intersect(['com_alfa.dialogs'], $result['used']))], [null, ['com_alfa.dialogs']]);
$result = $drawn(static fn () => ChartHelper::attach(['key' => 'takings', 'kind' => 'bars', 'labels' => [], 'series' => []]));
$check('[AR4] a chart (ChartHelper::attach()): no unknown asset, com_alfa.charts in use', [$result['unknown'], array_values(array_intersect(['com_alfa.charts'], $result['used']))], [null, ['com_alfa.charts']]);

// ── AR1 ─────────────────────────────────────────────────────────────────────
echo "AR1 every place that asks for one\n";

/**
 * A PHP file with its comments blanked, its lines kept.
 */
$code = static function (string $source): string {
    $kept = '';

    foreach (token_get_all($source) as $token) {
        if (\is_array($token) && \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $kept .= str_repeat("\n", substr_count($token[1], "\n"));

            continue;
        }

        $kept .= \is_array($token) ? $token[1] : $token;
    }

    return $kept;
};
$folders = $installed
    ? [$component . '/layouts', $component . '/src', $siteLayouts, $siteSrc, $docroot . '/api/components/com_alfa/src', $docroot . '/plugins/system/alfasync', $docroot . '/plugins/console/alfa', $docroot . '/plugins/webservices/alfa']
    : [$component . '/administrator/layouts', $component . '/administrator/src', $component . '/site/layouts', $component . '/site/src', $component . '/api/src', $component . '/plugins', $component . '/modules'];
$asking = [];
$open = [];

foreach ($folders as $folder) {
    if (!is_dir($folder)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS)) as $file) {
        $path = $file->getPathname();

        // The component's own views draw only on its own pages, where Joomla has read its registry.
        if (!str_ends_with($path, '.php') || str_contains($path, '/tests/') || str_contains($path, '/vendor/') || preg_match('~/src/View/~', $path)) {
            continue;
        }

        $source = $code((string) file_get_contents($path));

        if (!preg_match_all("~->use(?:Script|Style|Preset)\\(\\s*'com_alfa\\.~", $source, $uses, PREG_OFFSET_CAPTURE)) {
            continue;
        }

        $name = substr($path, \strlen($folder) - \strlen(basename($folder)));
        // The functions of the file that read the registry and hand the manager on (CardAssets::registry()).
        preg_match_all('~function\s+(\w+)\s*\([^{]*\{(?:(?!\bfunction\b).)*?addExtensionRegistryFile\(\s*(?:name:\s*)?\'com_alfa\'~s', $source, $readers);

        foreach ($uses[0] as [$use, $offset]) {
            $before = substr($source, 0, $offset);
            $start = preg_match_all('/(?<![$\w>])function\b/', $before, $functions, PREG_OFFSET_CAPTURE) ? (int) end($functions[0])[1] : 0;
            $within = substr($before, $start);
            $site = $name . ':' . (substr_count($before, "\n") + 1);
            $asking[] = $name;
            $read = (bool) preg_match('~addExtensionRegistryFile\(\s*(?:name:\s*)?\'com_alfa\'~', $within);

            foreach ($readers[1] as $reader) {
                $read = $read || (bool) preg_match('~(self|static|\$this)(::|->)' . preg_quote($reader, '~') . '\(~', $within);
            }

            if (!$read) {
                $open[] = $site;
            }
        }
    }
}

$asking = array_values(array_unique($asking));
$check('[AR1] ★ every layout, field and helper that asks for a com_alfa asset reads com_alfa\'s registry first (' . \count($asking) . ' files)', $open, []);
$check('[AR1] the files this suite draws are among them', \count(array_filter($asking, static fn (string $file): bool => (bool) preg_match('~(form/field/accounts|places/picker|common/tabs|list/filter_form|SectiontrialField|CartruleGroupsField|Helper/Dialogs|Helper/ChartHelper|Helper/NotificationHelper)\.php$~', $file))), 9);

echo "\nasset registry: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
