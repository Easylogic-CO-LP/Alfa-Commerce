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

/** A method's body in a source: from its signature to the next method's, or to the end. */
$body = static function (string $source, string $signature): string {
    $start = strpos($source, $signature);

    if ($start === false) {
        return '';
    }

    $next = preg_match('~\n    (?:public|protected|private) (?:static )?function ~', $source, $match, PREG_OFFSET_CAPTURE, $start + \strlen($signature))
        ? $match[0][1] : \strlen($source);

    return substr($source, $start, $next - $start);
};
$asksTools = "authorise('alfa.tools', 'com_alfa')";
$toolsView = (string) file_get_contents($component . '/src/View/Tools/HtmlView.php');
$toolsController = (string) file_get_contents($component . '/src/Controller/ToolsController.php');
$toolsAjax = (string) file_get_contents($component . '/src/Controller/Traits/HasToolsAjaxTrait.php');
$exportPackage = $body($toolsController, 'public function exportPackage(): void');
preg_match("~add\\(self::ID, 'tours\\.export'.*?->meta\\('surface', '([a-z]+)'\\)~s", $provider, $toursExport);

$check('[TT3] ★ the page draws the Development tab with no check of its own',
    [\in_array('development', $tabs, true), str_contains($page, 'core.admin'), str_contains($page, 'authorise(')],
    [true, false, false]);
$check('[TT3] ★ the page, the package export and the tool actions each ask the Tools permission, and the export asks nothing else',
    [
        str_contains($body($toolsView, 'public function display($tpl = null): void'), $asksTools),
        str_contains($exportPackage, $asksTools) && !str_contains($exportPackage, 'core.admin'),
        str_contains($body($toolsAjax, 'private function ajaxGuard(): void'), $asksTools),
        $toursExport[1] ?? null,
    ],
    [true, true, true, 'development']);

echo "\ntools tabs: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
