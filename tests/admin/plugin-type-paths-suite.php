<?php

/**
 * A RECORD'S TYPE IS AN INSTALLED PLUGIN, AND A STORED TYPE OR LAYOUT THAT IS A PATH IS NEVER READ.
 *
 * A payment method, a shipping method, a checkout field and a product field keep the element of the plugin that runs
 * them as their type, and the code builds file paths from it: the plugin's layouts, a checkout field's chosen layout,
 * the template override of a product field's layout. A type saved as a path (the Type list was never checked on save)
 * had its file included from wherever the path led.
 *
 *   [PP1] ★ the one check (PluginType): a path, an empty type and a type no plugin of the group has are refused with a
 *         sentence; the record's own type, unchanged, is kept.
 *   [PP2] ★ each of the four tables refuses to store a row whose type is a path or names no installed plugin, so the
 *         edit screen, Save as Copy, a batch and the REST API are refused alike (the DB suite plugin-type-save saves
 *         through the form and REST on a real shop).
 *   [PP3] ★ each path builder given a stored type or layout that is a path reads nothing from it: the storefront
 *         layout of a product field, a plugin's own layout (administrator and storefront), a checkout field's drawing
 *         (its type, its chosen layout, its chosen template); a real plugin's layout still resolves.
 *   [PP4] ★ a refusal that names the plugin of a stored type names one that is no plugin in plain words, never
 *         stopping on it: an order's delete, the provider refunds of a payment.
 *
 * Joomla's administrator application with a database that holds nothing; the planted files live in the system's
 * temporary folder, reached by a path of ../ from the plugins' folders, and are removed at the end.
 *
 *   php tests/admin/plugin-type-paths-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/plugin-type-paths-suite.php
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
$adminLanguage = $installed ? null : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($adminSrc . '/Helper/AlfaHelper.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

// The site's configuration as this run names it: a database no one listens on, so nothing reaches one.
final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'plugin_type_paths_suite';
    public $password = '';
    public $db = 'plugin_type_paths_suite';
    public $dbprefix = 'x_';
    public $secret = 'plugin-type-paths-suite';
    public $live_site = '';
    public $debug = false;
    public $session_handler = 'none';
    public $lifetime = 15;
    public $offset = 'UTC';
    public $caching = 0;
    public $cache_handler = 'file';
    public $error_reporting = 'default';
    public $sitename = 'Shop';
    public $log_path = '';
}

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\PluginLayoutHelper;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginType;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Helper\Layout as SiteLayout;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;

/** What the planted files record when they run. */
final class PluginTypePathsPlanted
{
    /** @var list<string> */
    public static array $ran = [];
}

final class PluginTypePathsDatabase extends \Joomla\Database\Mysqli\MysqliDriver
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
        return new PluginTypePathsStatement();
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
        $columns = ['id' => 'int', 'type' => 'varchar', 'state' => 'tinyint', 'placement' => 'varchar'];

        if ($typeOnly) {
            return $columns;
        }

        $described = [];

        foreach ($columns as $name => $kind) {
            $described[$name] = (object) [
                'Field' => $name, 'Type' => $kind, 'Collation' => null, 'Null' => 'YES', 'Key' => $name === 'id' ? 'PRI' : '',
                'Default' => null, 'Extra' => $name === 'id' ? 'auto_increment' : '', 'Privileges' => '', 'Comment' => '',
            ];
        }

        return $described;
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
final class PluginTypePathsStatement implements \Joomla\Database\StatementInterface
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
    new PluginTypePathsDatabase(['host' => '127.0.0.1:1', 'user' => 'none', 'password' => '', 'database' => 'none', 'prefix' => 'x_']),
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

// This copy's sentences, in repository mode (the docroot's own component may be older than the copy).
if ($adminLanguage !== null) {
    $strings = parse_ini_file($adminLanguage, false, INI_SCANNER_RAW) ?: [];
    $own = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
    $own->setValue($app->getLanguage(), array_map(static fn (string $text): string => str_replace('\\"', '"', $text), $strings) + $own->getValue($app->getLanguage()));
}

$app->loadDocument();
(new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
    ->setValue($app, (object) ['template' => 'atum', 'params' => new \Joomla\Registry\Registry(), 'parent' => '', 'inheritable' => 0]);
$app->set('themeInherits', '');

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
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};
$skip = static function (string $reason) use (&$skipped): void {
    $skipped++;
    echo "  skip  {$reason}\n";
};

// The planted folder: the files a path in a stored type or layout would reach, each saying when it runs.
$plant = (string) realpath(sys_get_temp_dir()) . '/plugin-type-paths-' . bin2hex(random_bytes(4));
$planted = [
    'tmpl/default.php',
    'named.php',
    'html/plg_alfa-form-fields_choice/named.php',
];

foreach ($planted as $file) {
    @mkdir(\dirname($plant . '/' . $file), 0700, true);
    file_put_contents($plant . '/' . $file, '<?php PluginTypePathsPlanted::$ran[] = ' . var_export($file, true) . ';');
}

// From any folder of the site, down to the planted folder: deeper than any site's folders are.
$up = str_repeat('../', 24) . ltrim($plant, '/');
$planted = static function (callable $read): array {
    PluginTypePathsPlanted::$ran = [];
    $level = ob_get_level();
    ob_start();
    $thrown = null;

    try {
        $result = $read();
    } catch (Throwable $e) {
        $result = null;
        $thrown = $e::class;
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }

    return ['ran' => PluginTypePathsPlanted::$ran, 'result' => $result, 'thrown' => $thrown];
};
// Whether a layout would read from the planted folder.
$reaches = static function (mixed $layout) use ($plant): bool {
    if (!$layout instanceof FileLayout) {
        return false;
    }

    foreach ($layout->getIncludePaths() as $path) {
        if (str_starts_with((string) realpath((string) $path), $plant)) {
            return true;
        }
    }

    return false;
};
$exists = static fn (string $class, string $method = ''): bool => class_exists($class) && ($method === '' || method_exists($class, $method));

echo "A record's type is an installed plugin, and a stored type or layout that is a path is never read\n" . str_repeat('=', 70) . "\n";

// ── PP1 ─────────────────────────────────────────────────────────────────────
echo "PP1 the one check\n";
$refusal = static fn (string $type, ?string $stored = null): ?string => class_exists(PluginType::class) ? PluginType::refusal(group: 'alfa-payments', type: $type, stored: $stored) : null;
$check(
    '[PP1] ★ a path, an empty type and a type no plugin of the group has are refused with their sentence',
    [$refusal('../../../../tmp/x'), $refusal(''), $refusal('noplugin-pt')],
    [
        Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_A_NAME', '../../../../tmp/x'),
        Text::_('COM_ALFA_PLUGIN_TYPE_EMPTY'),
        Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_INSTALLED', 'noplugin-pt'),
    ],
);
$check(
    '[PP1] ★ the record\'s own type, unchanged, is kept though its plugin is gone; a path is refused even unchanged; a value with markup is shown as text',
    [$refusal('noplugin-pt', 'noplugin-pt'), $refusal('../x', '../x') !== '', $refusal('<b>x</b>')],
    ['', true, Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_A_NAME', '&lt;b&gt;x&lt;/b&gt;')],
);

// ── PP2 ─────────────────────────────────────────────────────────────────────
echo "PP2 the four tables\n";
$db = $container->get(\Joomla\Database\DatabaseInterface::class);

foreach (['Payment' => 'alfa-payments', 'Shipment' => 'alfa-shipments', 'Formfield' => 'alfa-form-fields', 'Itemfield' => 'alfa-item-fields'] as $kind => $group) {
    $class = 'Alfa\\Component\\Alfa\\Administrator\\Table\\' . $kind . 'Table';
    $stored = [];

    foreach (['../../../../tmp/x', 'noplugin-pt'] as $type) {
        $table = new $class($db);
        $table->type = $type;
        $table->placement = '';
        $stored[] = [$table->check(), (string) $table->getError()];
    }

    $check(
        "[PP2] ★ {$kind}Table refuses a row whose type is a path, and one whose type no plugin of {$group} has, saying why",
        $stored,
        [[false, Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_A_NAME', '../../../../tmp/x')], [false, Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_INSTALLED', 'noplugin-pt')]],
    );
}

// ── PP3 ─────────────────────────────────────────────────────────────────────
echo "PP3 the path builders\n";
// A product field's layout, as the order's and the cart builder's popups draw it: a stored type that is a path.
$read = $planted(static function () use ($up): string {
    return PluginLayoutHelper::storefrontLayout('alfa-item-fields', $up, 'default')->render([]);
});
$check('[PP3] ★ a product field\'s storefront layout with a type that is a path runs nothing from where it leads', $read['ran'], []);
$read = $planted(static fn () => PluginLayoutHelper::storefrontLayout('alfa-item-fields', 'choice', $up . '/named'));
$check('[PP3] ★ and with a layout that is a path, offers nothing from where it leads', $reaches($read['result']), false);

$paymentsPlugin = is_dir(JPATH_PLUGINS . '/alfa-payments/standard/tmpl') ? 'standard' : null;

if ($paymentsPlugin === null) {
    $skip('[PP3] a plugin\'s own layout: this site has no alfa-payments/standard/tmpl to read through');
} else {
    $read = $planted(static fn () => PluginLayoutHelper::pluginLayout('alfa-payments', 'standard', $up . '/named'));
    $check('[PP3] ★ a plugin\'s own layout (administrator) with a layout that is a path offers nothing from where it leads', [$reaches($read['result']), $read['ran']], [false, []]);
    $read = $planted(static fn () => SiteLayout::pluginLayout('alfa-payments', 'standard', $up . '/named'));
    $check('[PP3] ★ a plugin\'s own layout (storefront) likewise', [$reaches($read['result']), $read['ran']], [false, []]);
    $read = $planted(static fn () => PluginLayoutHelper::pluginLayout('alfa-payments', $up, 'action_button'));
    $check('[PP3] a plugin\'s own layout with a type that is a path offers nothing from where it leads', [$reaches($read['result']), $read['ran']], [false, []]);
}

// A checkout field's drawing: its stored type, its chosen layout, its chosen template.
$field = static fn (string $type, string $layout): object => (object) [
    'id' => 9, 'type' => $type, 'field_name' => 'pt_field', 'params' => json_encode([FieldsHelper::DISPLAY_LAYOUT => $layout]),
];
$drawn = [];

foreach (['type' => $field($up, ''), 'layout' => $field('choice', '_:' . $up . '/named'), 'template' => $field('choice', $up . ':named')] as $what => $stored) {
    $drawn[$what] = $planted(static fn () => FieldsHelper::render('com_alfa.order', $stored))['ran'];
}

$check('[PP3] ★ a checkout field whose stored type, chosen layout or chosen template is a path runs nothing from where it leads', $drawn, ['type' => [], 'layout' => [], 'template' => []]);

// A real plugin's layout still resolves.
$resolve = new ReflectionMethod(FieldsHelper::class, 'resolveLayoutPath');
$choiceDefault = JPATH_PLUGINS . '/alfa-form-fields/choice/tmpl/default.php';

if (!is_file($choiceDefault)) {
    $skip('[PP3] a real checkout field\'s layout: this site has no alfa-form-fields/choice/tmpl/default.php');
} else {
    $check('[PP3] ★ a real checkout field type still resolves to its plugin\'s layout', $resolve->invoke(null, '', 'choice'), $choiceDefault);
}

$itemLayout = glob(JPATH_PLUGINS . '/alfa-item-fields/*/tmpl/*.php') ?: [];

if ($itemLayout === []) {
    $skip('[PP3] a real product field\'s storefront layout: this site has no alfa-item-fields plugin with a layout');
} else {
    $real = PluginLayoutHelper::storefrontLayout('alfa-item-fields', basename(\dirname($itemLayout[0], 2)), basename($itemLayout[0], '.php'));
    $check('[PP3] ★ a real product field\'s storefront layout still resolves, from its plugin\'s folder first', $real->getIncludePaths()[0] ?? null, \dirname($itemLayout[0]));
}

// ── PP4 ─────────────────────────────────────────────────────────────────────
echo "PP4 a refusal naming the plugin of a stored type\n";
$none = Text::_('COM_ALFA_PLUGIN_NAME_NONE');
$check(
    '[PP4] a stored type that is no plugin is named in plain words, a plugin\'s identity by its name',
    $exists(AlfaPluginHelper::class, 'storedName') ? [AlfaPluginHelper::get()->storedName('alfa-payments', $up), AlfaPluginHelper::get()->storedName('alfa-payments', 'standard')] : null,
    [$none, 'standard'],
);
$ledger = $planted(static fn () => (new ReflectionMethod(PaymentLedger::class, 'askGateway'))->invoke(null, (object) ['id' => 5, 'id_order' => 1, 'payment_method_type' => '../x']));
$check(
    '[PP4] ★ a payment whose stored type is a path: its provider refunds cannot be read, said with the plugin named in plain words, nothing thrown',
    [$ledger['thrown'], $ledger['result']['plugin'] ?? null],
    [null, $none],
);
$order = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
$event = new \Alfa\Component\Alfa\Administrator\Event\Payments\AdminOrderDeleteEvent('onAdminOrderDelete', ['subject' => (object) ['id' => 7], 'method' => (object) ['id' => 5]]);
$asked = $planted(static fn () => (new ReflectionMethod($order, 'askPluginOfRecordToDelete'))->invoke($order, 'alfa-payments', '../x', $event, 7));
$refusals = (new ReflectionProperty($order, 'deleteRefusals'))->getValue($order);
$check(
    '[PP4] ★ an order whose payment\'s stored type is a path is not deleted, said with the plugin named in plain words, nothing thrown',
    [$asked['thrown'], $asked['result'], str_contains((string) ($refusals[0] ?? ''), $none)],
    [null, false, true],
);

// ── the planted folder removed ─────────────────────────────────────────────────
foreach (['tmpl/default.php', 'named.php', 'html/plg_alfa-form-fields_choice/named.php'] as $file) {
    @unlink($plant . '/' . $file);
}

foreach (['html/plg_alfa-form-fields_choice', 'html', 'tmpl', ''] as $folder) {
    @rmdir(rtrim($plant . '/' . $folder, '/'));
}

$check('the planted folder is gone', is_dir($plant), false);

echo "\nplugin type paths: {$pass} passed, {$fail} failed, {$skipped} skipped\n";

exit($fail === 0 ? 0 : 1);
