<?php

/**
 * THE CART MODULE SHOWS PRICES AS THE VISITOR'S USER GROUP SEES THEM, UNLESS AN INSTANCE SAYS SHOW OR HIDE.
 *
 * The owner's plan of 14 Dec: each of the module's price settings gains a third choice, "As the visitor's user group",
 * the default, beside Show and Hide. With it the module shows what the visitor's group sees on the product page. The
 * resolution is the shop's own: PriceSettings::get() for the visitor, and the instance's own Show or Hide over it,
 * setting by setting, by PriceSettings::merge(), the rule a customer group's own display goes over the Options by. No
 * second logic in the module.
 *
 *   [CM1] ★ the module's thirteen price settings are the shop's (PriceSettings::FIELDS), each a list whose first
 *         choice, and default, is "As the visitor's user group" (stored empty), then Show and Hide; a label setting
 *         shows while its price is not hidden; the choice has its words.
 *   [CM2] ★ the one rule (PriceSettings::merge()): an own 0 or 1 goes over the display inherited, an empty or missing
 *         value takes it, other keys are ignored; the module's settings are that rule over PriceSettings::get(), in
 *         the module's one place, and both AJAX answers draw with the settings of the instance that asked (module_id,
 *         sent by the module's script from its root).
 *   [CM3] ★ on a site, in this process's copies of the groups' displays and of the modules (sealed): a guest sees the
 *         guest group's display in the module, a signed-in customer of Registered sees Registered's; an instance's
 *         own Show or Hide goes over them for that setting alone, and empty choices follow the group; two instances on
 *         one page, each read by its id as its AJAX answer reads it, keep their own; T1 nothing of the shop's changed.
 *
 *   php tests/modules/cart-module-suite.php joomla=<docroot>     (from the repository: CM1 and CM2; CM3 SKIPs)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/cart-module-suite.php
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
    $options[$name] = $value;
}

// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "Run with joomla=<docroot> from the repository: Joomla's classes are read.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
}

// The code the arms read and run: the repository's, or the installed copies this suite belongs to.
$sources = $installed
    ? ['admin' => $component, 'site' => JPATH_SITE . '/components/com_alfa', 'module' => JPATH_SITE . '/modules/mod_alfa_cart']
    : ['admin' => $component . '/administrator', 'site' => $component . '/site', 'module' => $component . '/modules/mod_alfa_cart'];
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $sources['admin'] . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $sources['site'] . '/src');
\JLoader::registerNamespace('Alfa\\Module\\AlfaCart\\Site', $sources['module'] . '/src');
$moduleLanguage = $installed ? JPATH_SITE . '/language/en-GB/mod_alfa_cart.ini' : $sources['module'] . '/language/en-GB/mod_alfa_cart.ini';

use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Module\AlfaCart\Site\Helper\AlfaCartHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

$pass = 0;
$fail = 0;
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ",
        json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "The cart module's prices follow the visitor's user group\n", str_repeat('=', 70), "\n";

// ── CM1 ─────────────────────────────────────────────────────────────────────
echo "CM1 the settings\n";
$manifest = simplexml_load_file($sources['module'] . '/mod_alfa_cart.xml');
$words = parse_ini_file($moduleLanguage, false, INI_SCANNER_RAW) ?: [];
$settings = [];
$shapes = [];

foreach ($manifest ? $manifest->xpath('//fieldset[@name="price_display"]//field[@name]') : [] as $field) {
    $name = (string) $field['name'];
    $settings[] = $name;
    $choices = [];

    foreach ($field->option as $option) {
        $choices[] = [(string) $option['value'], (string) $option];
    }

    $shapes[$name] = [(string) $field['type'], (string) $field['default'], $choices, (string) ($field['showon'] ?? '')];
}

$check('[CM1] ★ the module\'s price settings are the shop\'s thirteen, by name', [count($settings), array_values(array_diff(PriceSettings::FIELDS, $settings)), array_values(array_diff($settings, PriceSettings::FIELDS))], [13, [], []]);
$want = [];

foreach (PriceSettings::FIELDS as $name) {
    $price = str_ends_with($name, '_label') ? substr($name, 0, -\strlen('_label')) : '';
    $want[$name] = ['list', '', [['', 'MOD_ALFA_CART_PRICE_AS_GROUP'], ['1', 'JSHOW'], ['0', 'JHIDE']], $price === '' ? '' : $price . '!:0'];
}

ksort($shapes);
ksort($want);
$check('[CM1] ★ each a list: "As the visitor\'s user group" first and by default (stored empty), then Show and Hide; a label setting shows while its price is not hidden', $shapes, $want);
$check('[CM1] the choice and the settings\' note say it in words', [
    $words['MOD_ALFA_CART_PRICE_AS_GROUP'] ?? '',
    str_contains((string) ($words['MOD_ALFA_CART_PRICE_NOTE_DESC'] ?? ''), 'user group'),
], ['As the visitor\'s user group', true]);

// ── CM2 ─────────────────────────────────────────────────────────────────────
echo "CM2 the one rule\n";
$base = array_fill_keys(PriceSettings::FIELDS, 1);
$base['tax_amount_show'] = 0;
$own = ['base_price_show' => '', 'tax_amount_show' => '1', 'final_price_show' => '0', 'final_price_show_label' => 0, 'discount_amount_show' => null, 'other' => '0'];
$merged = PriceSettings::merge(own: $own, base: $base);
$check('[CM2] ★ an own 0 or 1 goes over the inherited display; an empty, null or missing value takes it; other keys are ignored', [
    $merged['base_price_show'], $merged['tax_amount_show'], $merged['final_price_show'], $merged['final_price_show_label'],
    $merged['discount_amount_show'], $merged['price_breakdown_show'], array_keys($merged) === PriceSettings::FIELDS,
], [1, 1, 0, 0, 1, 1, true]);
$helper = (string) file_get_contents($sources['module'] . '/src/Helper/AlfaCartHelper.php');
$script = (string) file_get_contents($sources['module'] . '/media/js/cart.js');
$root = (string) file_get_contents($sources['module'] . '/tmpl/default.php');
$check('[CM2] ★ the module\'s settings are that rule over the visitor\'s display, in one place; no builder of its own', [
    substr_count($helper, 'PriceSettings::merge(own: $params->toArray(), base: PriceSettings::get())'),
    substr_count($helper, 'PriceSettings::make('),
], [1, 0]);
$check('[CM2] ★ both AJAX answers draw with the asking instance\'s settings: the script sends its root\'s id with each request', [
    substr_count($helper, 'self::instanceParams('),
    substr_count($helper, "ModuleHelper::getModule('mod_alfa_cart')"),
    substr_count($script, "&module_id=' + moduleId"),
    str_contains($script, "const moduleId = encodeURIComponent(cartOuter.dataset.moduleId || '0');"),
    str_contains($root, 'data-module-id="<?php echo (int) $module->id; ?>"'),
], [2, 1, 2, true, true]);

// ── CM3 ─────────────────────────────────────────────────────────────────────
if (!$installed) {
    echo "  SKIP [CM3] the groups' displays and two instances need a site: run the installed copy\n";
    echo "\ncart module: {$pass} passed, {$fail} failed\n";
    exit($fail > 0 ? 1 : 0);
}

echo "CM3 the visitor's group, and the instance's own choice\n";
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
MailOff::engage();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();
$guestGroup = (int) ComponentHelper::getParams('com_users')->get('guest_usergroup', 9);
$memberGroup = (int) ComponentHelper::getParams('com_users')->get('new_usertype', 2);
$public = 1;

// A display for each group, every setting stated, so what a visitor sees is that display whatever the Options say.
$guestDisplay = array_combine(PriceSettings::FIELDS, [1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0]);
$memberDisplay = array_combine(PriceSettings::FIELDS, [0, 0, 1, 1, 1, 1, 0, 0, 1, 1, 0, 1, 1]);
$result = ['error' => 'not run'];

// The groups' displays and the modules in this process's copies, sealed: the run's rows are written there alone.
ProcessSeam::engage($db, 'alfa_usergroups', 'modules');
ProcessSeam::seal();

try {
    $display = static function (int $groupId, ?array $settings) use ($db): void {
        $enable = $settings === null ? '0' : '1';
        $json = json_encode((object) ($settings ?? []));
        $exists = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_usergroups') . ' WHERE usergroup_id = ' . $groupId)->loadResult() > 0;

        if ($exists) {
            $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_usergroups') . ' SET prices_enable = ' . $db->quote($enable)
                . ', prices_display = ' . $db->quote($json) . ' WHERE usergroup_id = ' . $groupId)->execute();
        } else {
            $row = (object) ['usergroup_id' => $groupId, 'prices_enable' => $enable, 'prices_display' => $json];
            $db->insertObject('#__alfa_usergroups', $row);
        }
    };
    // Only the two groups have displays of their own; every other group follows the Options, Public among them.
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_usergroups') . " SET prices_enable = '0'")->execute();
    $display($public, null);
    $display($guestGroup, $guestDisplay);
    $display($memberGroup, $memberDisplay);

    // A signed-in customer of the members' group: an account object holding that group and Public, as Joomla
    // authorises a member (its id is the run's own and never stored).
    $member = new class ($memberGroup, $public) extends User {
        public function __construct(private readonly int $memberGroup, private readonly int $publicGroup)
        {
            parent::__construct();
            $this->id = 900000000 + random_int(1, 99999);
            $this->guest = 0;
        }

        public function getAuthorisedGroups()
        {
            return [$this->publicGroup, $this->memberGroup];
        }
    };
    $as = static function (User $visitor, array $params) use ($app): array {
        $app->loadIdentity($visitor);

        return AlfaCartHelper::buildPriceSettings(new Registry($params));
    };
    $inheritAll = array_fill_keys(PriceSettings::FIELDS, '');

    // Two instances of the module, as Joomla stores them: one leaving every setting to the group, one hiding the final
    // price and showing the tax.
    $instance = static function (string $title, array $params) use ($db): int {
        $row = (object) [
            'title' => $title, 'note' => '', 'content' => '', 'ordering' => 0, 'position' => 'cm3-run',
            'published' => 1, 'module' => 'mod_alfa_cart', 'access' => 1, 'showtitle' => 0,
            'params' => json_encode($params), 'client_id' => 0, 'language' => '*',
        ];
        $db->insertObject('#__modules', $row, 'id');

        return (int) $row->id;
    };
    $first = $instance('CM3 inherit', $inheritAll);
    $second = $instance('CM3 own', ['final_price_show' => '0', 'tax_amount_show' => '1'] + $inheritAll);
    $askedBy = static function (int $id): array {
        return AlfaCartHelper::buildPriceSettings(AlfaCartHelper::instanceParams(new Input(['module_id' => (string) $id])) ?? new Registry());
    };
    $app->loadIdentity(new User(0));

    $result = [
        'guest' => $as(new User(0), []),
        'guestEmpty' => $as(new User(0), $inheritAll),
        'guestOwn' => $as(new User(0), ['tax_amount_show' => '0', 'final_price_show_label' => '1', 'base_price_show' => ''] + $inheritAll),
        'member' => $as($member, $inheritAll),
        'memberOwn' => $as($member, ['final_price_show' => '1'] + $inheritAll),
        'firstAsked' => (static function () use ($app, $askedBy, $first): array {
            $app->loadIdentity(new User(0));

            return $askedBy($first);
        })(),
        'secondAsked' => $askedBy($second),
    ];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
    $app->loadIdentity(new User(0));
}

if (isset($result['error'])) {
    $check('[CM3] the run reached its arms', $result['error'], 'no Throwable');
} else {
    $check('[CM3] ★ a guest sees the guest group\'s display in the module, every setting left to the group', $result['guest'], $guestDisplay);
    $check('[CM3] ★ settings saved as "As the visitor\'s user group" (empty) follow the group', $result['guestEmpty'], $guestDisplay);
    $check('[CM3] ★ an instance\'s own Hide and Show go over the group for those settings alone', $result['guestOwn'],
        ['tax_amount_show' => 0, 'final_price_show_label' => 1] + $guestDisplay);
    $check('[CM3] ★ a signed-in customer of Registered sees Registered\'s display', $result['member'], $memberDisplay);
    $check('[CM3] ★ and the instance\'s own Show over it', $result['memberOwn'], ['final_price_show' => 1] + $memberDisplay);
    $check('[CM3] ★ two instances on one page, each read by its id as its AJAX answer reads it, keep their own', [$result['firstAsked'], $result['secondAsked']],
        [$guestDisplay, ['final_price_show' => 0, 'tax_amount_show' => 1] + $guestDisplay]);
}

$check('[T1] ★ no row of the shop\'s changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\ncart module: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
