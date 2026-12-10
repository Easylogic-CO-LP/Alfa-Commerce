<?php

/**
 * NO CATEGORY LEAVES ITS PARENT'S LISTING FOR SITTING DEEP: THE TREE IS READ AT EVERY LEVEL, A DISPLAY DEPTH ONLY TRIMS
 * WHAT IS SHOWN.
 *
 *   CD1  ★ a chain of twelve nested categories: the first one's descendants are all eleven below it, the deepest
 *        included (the tree was read ten levels deep, so the eleventh and twelfth left their parents' listings);
 *   CD2  ★ the tree under it holds every level;
 *   CD3  ★ a display depth (a module's levels) trims what is returned and nothing else: three levels asked, three
 *        returned, the full tree still every level;
 *   CD4  the listing (a category's products with its subcategories) and the router read every level: neither names
 *        a depth.
 *
 * Disposable categories of this run's own in this process's copy of the categories table (harness ProcessSeam), the
 * process sealed while it writes and reads them: a statement that would write a table it holds no copy of is refused
 * before it runs, so no table of the shop's is written or locked, not for a moment. The category cache is cleaned
 * after, so no tree of this run is served later. untouched() finds no row of the shop's changed and nothing written
 * outside the copy, and every table's row count is compared with the count before the run, on a second connection, but
 * those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/category-depth-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
// The tree is read as a visitor reads it: a guest.
$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
};

$config = $app->getConfig();
$oracle = BackgroundTables::second();
// Every table's row count but those the shop writes on its own meanwhile (BackgroundTables), before the first write.
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

/** The levels of a tree: its deepest branch. */
$depth = static function (array $tree) use (&$depth): int {
    $deepest = 0;

    foreach ($tree as $node) {
        $deepest = max($deepest, 1 + $depth((array) ($node->children ?? [])));
    }

    return $deepest;
};

// The run's categories are rows of this process's copy of the categories table, outside a transaction (ProcessSeam).
ProcessSeam::engage($db, 'alfa_categories');
ProcessSeam::seal();

try {
    $chain = [];
    $parent = 0;

    for ($level = 0; $level < 12; $level++) {
        $db->setQuery(
            "INSERT INTO `{$p}alfa_categories` (parent_id, meta_data, layouts, list_options, state, modified, ordering)"
            . " VALUES ({$parent}, '{}', '{}', '{}', 1, UTC_TIMESTAMP(), 0)",
        )->execute();
        $parent = (int) $db->insertid();
        $chain[] = $parent;
    }

    CategoryHelper::clearCache();
    $root = $chain[0];

    echo "CD1 the descendants, CD2 the tree, CD3 a display depth\n";
    $check('CD1 ★ every category below the first, the twelfth included', CategoryHelper::getDescendantIds($root), \array_slice($chain, 1));
    $check('CD2 ★ the tree under it holds every level', $depth(CategoryHelper::getCategoryTree($root)), 11);
    $check('CD3 ★ three levels asked, three returned', [$depth(CategoryHelper::getCategoryTree($root, 3)), \count(CategoryHelper::getDescendantIds($root, 3))], [3, 3]);
    $check('CD3 ★ the full tree is still every level after a trimmed read', $depth(CategoryHelper::getCategoryTree($root)), 11);
} finally {
    ProcessSeam::unseal();
    CategoryHelper::clearCache();
}

echo "CD4 the readers\n";
$sources = [
    'the listing' => JPATH_ROOT . '/components/com_alfa/src/Model/ItemsModel.php',
    'the router' => JPATH_ROOT . '/components/com_alfa/src/Service/Router.php',
];

foreach ($sources as $what => $file) {
    $source = (string) file_get_contents($file);
    preg_match_all('/getDescendantIds\(([^)]*)\)/', $source, $calls);
    $check('CD4 ' . $what . ' reads every level (no depth named)', array_values(array_filter($calls[1], static fn (string $args): bool => str_contains($args, ','))), []);
}

$check('no row of the shop\'s changed, and nothing written outside this process\'s copy', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'census');
$check('every table holds exactly the rows it held, the categories among them (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\ncategory depth: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
