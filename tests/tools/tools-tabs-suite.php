<?php

/**
 * EVERY WAY INTO TOOLS OPENS A TAB THE TOOLS PAGE HAS, AND EVERY TAB ANSWERS TO THE PERMISSION ITS ACTIONS ASK.
 *
 * The Tools page draws its tabs in tmpl/tools/default.php (Maintenance, Background, Security, Extensions, Development)
 * and opens the one a link's anchor names (view=tools#security): Joomla's tab element activates the tab whose id the
 * address's hash names, and an anchor no tab has opens the last tab used, or the first. The page and its actions answer
 * to the Tools permission (alfa.tools): Super Users hold it, any other group once a Super User grants it.
 *
 * What this pins, without a database, on the files the package ships (PackageHelper::enumerateShippedFiles()):
 *
 *   [TT1] ★ every link to a tab of Tools in the shipped code names a tab the Tools page draws.
 *   [TT2] ★ the API routes page's way back opens the Security tab, which holds its card; the notice of a content
 *         language added opens the Maintenance tab, where Backfill empty translations is; the strings of the API
 *         routes page name Joomla's permission as Joomla names it (Web Services Login).
 *   [TT3] ★ the Development tab answers to the Tools permission alone, as the page and the actions it holds do: the
 *         page draws it with no check of its own, and the page, the package export and the tool actions (the tours'
 *         export among them, declared on the Development tab) each ask alfa.tools.
 *   [TT4] ★ no en-GB string of the package names a screen or a tab that is gone (Tools > Database Sync, Tools, Tasks
 *         or Tools > Tasks, Tools > Reset and clear) nor Joomla's Web Services Login as API Login.
 *   [TT5] ★ one thing, one name: the action that applies the stock movements still owed is named by its title on the
 *         Background screen as in every notice; a label's place under the short description and in the description
 *         is named as an item field's is; the menu names the stock movements as their page does.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/tools/tools-tabs-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
// The administrator directory from __DIR__, booted through administrator/includes like the real backend.
define('JPATH_BASE', \dirname(__DIR__, 4));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=tools';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;
use Alfa\Component\Alfa\Administrator\Service\Setup\ContentLanguageAddedNotice;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();

$component = JPATH_ADMINISTRATOR . '/components/com_alfa';
$pass = 0;
$fail = 0;

/**
 * @param string $what What is being asserted, in words.
 * @param mixed  $got  What the code did.
 * @param mixed  $want What it had to do.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "Every way into Tools opens a tab the Tools page has\n", str_repeat('=', 70), "\n";

$page = (string) file_get_contents($component . '/tmpl/tools/default.php');
preg_match_all("~uitab\\.addTab',\\s*'alfaTools',\\s*'([A-Za-z0-9_-]+)'~", $page, $found);
$tabs = $found[1];

/** The part of the Tools page one tab draws: from its addTab to the next endTab. */
$tabBody = static function (string $id) use ($page): string {
    $start = strpos($page, "'uitab.addTab', 'alfaTools', '" . $id . "'");

    if ($start === false) {
        return '';
    }

    $end = strpos($page, "'uitab.endTab'", $start);

    return substr($page, $start, $end === false ? null : $end - $start);
};

// The shipped files, by their live paths; the code and the texts among them.
$shipped = PackageHelper::enumerateShippedFiles(installRoot: JPATH_ROOT);
$texts = array_filter($shipped, static fn (array $file): bool => (bool) preg_match('~\.(php|js|ini|xml|json)$~', $file['repo'])
    && !str_ends_with($file['repo'], '.min.js') && !str_starts_with($file['repo'], 'tests/'));

// [TT1]
echo "\nthe links to a tab of Tools\n";
$links = [];
$strays = [];

foreach ($texts as $live => $file) {
    $source = (string) @file_get_contents($file['abs']);

    if (!preg_match_all('~view=tools#([A-Za-z0-9_-]+)~', $source, $anchors)) {
        continue;
    }

    foreach ($anchors[1] as $anchor) {
        $links[] = $anchor;

        if (!\in_array($anchor, $tabs, true)) {
            $strays[] = $file['repo'] . ' #' . $anchor;
        }
    }
}

$check('[TT1] the Tools page draws its five tabs', $tabs, ['maintenance', 'tasks', 'security', 'extensions', 'development']);
$check('[TT1] the shipped files were read, and links into a tab of Tools found among them', [\count($texts) > 200, \count($links) >= 3], [true, true]);
$check('[TT1] ★ every link to a tab of Tools names a tab the page draws', $strays, []);

// [TT2]
echo "\nthe API routes page and the content language notice\n";
$apiRoutesView = (string) file_get_contents($component . '/src/View/Apiroutes/HtmlView.php');
$check('[TT2] ★ the API routes page\'s way back opens the Security tab, and that tab holds the card that opens the page',
    [str_contains($apiRoutesView, "'index.php?option=com_alfa&view=tools#security'"), str_contains($tabBody('security'), 'view=apiroutes')],
    [true, true]);

$provider = (string) file_get_contents($component . '/src/Service/Tools/CoreToolProvider.php');
preg_match("~add\\(self::ID, 'tools\\.backfill'.*?->meta\\('surface', '([a-z]+)'\\)~s", $provider, $backfill);
$check('[TT2] ★ the notice of a content language added opens the Maintenance tab, where Backfill empty translations is',
    [ContentLanguageAddedNotice::BACKFILL_URL, $backfill[1] ?? null, str_contains($tabBody('maintenance'), "\$renderSurface('maintenance')")],
    ['index.php?option=com_alfa&view=tools#maintenance', 'maintenance', true]);

$english = Language::getInstance('en-GB');
$english->load('joomla', JPATH_ADMINISTRATOR);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$joomlaName = $english->_('JACTION_LOGIN_API');
$check('[TT2] the API routes page names Joomla\'s permission as Joomla names it',
    [
        $joomlaName !== 'JACTION_LOGIN_API',
        str_contains($english->_('COM_ALFA_TOOLS_API_ROUTES_TOKEN_RULE'), $joomlaName),
        str_contains($english->_('COM_ALFA_TOOLS_API_ROUTES_API_LOGIN_YES'), $joomlaName),
        str_contains($english->_('COM_ALFA_TOOLS_API_ROUTES_API_LOGIN_NO'), $joomlaName),
    ],
    [true, true, true, true]);

// [TT3]
echo "\nthe Development tab\n";

/**
 * A method of a source, found by its name whatever its parameters and return type (a guard that gains a parameter is
 * still found): from its declaration to the next method's, or to the end; null when the source declares no method of
 * that name, which the check says as such, never as an empty body that passes or fails by accident.
 */
$declared = '~\n    (?:(?:public|protected|private|static|final|abstract) )*function ';
$body = static function (string $source, string $name) use ($declared): ?string {
    if (preg_match($declared . preg_quote($name, '~') . '\(~', $source, $found, PREG_OFFSET_CAPTURE) !== 1) {
        return null;
    }

    $start = $found[0][1];
    $next = preg_match($declared . '~', $source, $match, PREG_OFFSET_CAPTURE, $start + \strlen($found[0][0]))
        ? $match[0][1] : \strlen($source);

    return substr($source, $start, $next - $start);
};
$asksTools = "authorise('alfa.tools', 'com_alfa')";
$asks = static fn (?string $method, string $name): bool|string => $method === null ? "{$name}(): not found" : str_contains($method, $asksTools);
$toolsView = (string) file_get_contents($component . '/src/View/Tools/HtmlView.php');
$toolsController = (string) file_get_contents($component . '/src/Controller/ToolsController.php');
$toolsAjax = (string) file_get_contents($component . '/src/Controller/Traits/HasToolsAjaxTrait.php');
$exportPackage = $body($toolsController, 'exportPackage');
preg_match("~add\\(self::ID, 'tours\\.export'.*?->meta\\('surface', '([a-z]+)'\\)~s", $provider, $toursExport);

$check('[TT3] ★ the page draws the Development tab with no check of its own',
    [\in_array('development', $tabs, true), str_contains($page, 'core.admin'), str_contains($page, 'authorise(')],
    [true, false, false]);
$check('[TT3] ★ the page, the package export and the tool actions each ask the Tools permission, and the export asks nothing else',
    [
        $asks($body($toolsView, 'display'), 'display'),
        $exportPackage === null ? 'exportPackage(): not found' : str_contains($exportPackage, $asksTools) && !str_contains($exportPackage, 'core.admin'),
        $asks($body($toolsAjax, 'ajaxGuard'), 'ajaxGuard'),
        $toursExport[1] ?? null,
    ],
    [true, true, true, 'development']);

// [TT4]
echo "\nthe strings\n";
$stale = ['Database Sync', 'Tools, Tasks', 'Tools > Tasks', 'Tools &gt; Tasks', 'Reset and clear', 'Tools, Reset', 'API Login'];
$englishFiles = array_filter($shipped, static fn (array $file): bool => str_contains($file['repo'], '/en-GB/') && str_ends_with($file['repo'], '.ini'));
$stalePlaces = [];

foreach ($englishFiles as $file) {
    foreach (file($file['abs'], FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (!preg_match('~^([A-Za-z0-9_.-]+)\s*=\s*"(.*)"\s*$~', $line, $pair)) {
            continue;
        }

        foreach ($stale as $phrase) {
            if (str_contains($pair[2], $phrase)) {
                $stalePlaces[] = basename($file['repo']) . ' ' . $pair[1] . ': ' . $phrase;
            }
        }
    }
}

$check('[TT4] the en-GB files of the package were read', \count($englishFiles) >= 20, true);
$check('[TT4] ★ no en-GB string names a screen or a tab that is gone, nor Joomla\'s Web Services Login as API Login', $stalePlaces, []);

// [TT5]
echo "\none thing, one name\n";
$english->load('com_alfa.sys', JPATH_ADMINISTRATOR);
$tasksView = (string) file_get_contents($component . '/src/View/Tasks/HtmlView.php');
$title = $english->_('COM_ALFA_TOOLS_STOCK_EFFECTS_TITLE');
$check('[TT5] ★ the Background screen names the action that applies the stock movements still owed by its title, the name every notice tells staff to run',
    [
        str_contains($tasksView, "'inventory.effects' => 'COM_ALFA_TOOLS_STOCK_EFFECTS_TITLE'"),
        $english->hasKey('COM_ALFA_TASKS_APPLY_STOCK'),
        str_contains($english->_('COM_ALFA_NOTIFY_STOCK_ORDER_EXHAUSTED_MSG'), $title),
        str_contains($english->_('COM_ALFA_TASKS_RUN_PENDING_DESC'), $title),
    ],
    [true, false, true, true]);
$check('[TT5] ★ a label\'s place under the short description and in the description is named as an item field\'s',
    [$english->_('COM_ALFA_DISCOUNT_TAG_SLOT_SHORT_DESC'), $english->_('COM_ALFA_DISCOUNT_TAG_SLOT_FULL_DESC')],
    [$english->_('COM_ALFA_ITEMFIELD_PLACEMENT_SHORT_DESCRIPTION'), $english->_('COM_ALFA_ITEMFIELD_PLACEMENT_FULL_DESCRIPTION')]);
$sysMenu = parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.sys.ini', false, INI_SCANNER_RAW) ?: [];
$check('[TT5] ★ the menu names the stock movements as their page does',
    [$english->_('COM_ALFA_TITLE_INVENTORYMOVEMENTS'), $sysMenu['COM_ALFA_TITLE_INVENTORYMOVEMENTS'] ?? null],
    [$english->_('COM_ALFA_INVENTORYMOVEMENTS_TITLE'), $english->_('COM_ALFA_INVENTORYMOVEMENTS_TITLE')]);

echo "\ntools tabs: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
