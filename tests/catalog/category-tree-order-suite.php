<?php

/**
 * EVERY CATEGORY SELECT LISTS THE CATEGORIES AS A TREE: EACH CATEGORY FOLLOWED BY ITS SUBCATEGORIES.
 *
 * The categories list gives its rows by parent, so the category selects listed every top category first, then every
 * second level one, then the third (seen on an Items menu item's Category and on a product's Categories). One walk,
 * AlfaHelper::treeOrder(), now orders the rows of every category select: the categories field (product, menu item,
 * module and list filter forms) and the batch's parent select.
 *
 *   [C1] the walk: each row followed by its subtree, siblings in the order the rows came in, a row whose parent is not
 *        among them a branch of its own where it stands, a cycle cut where it closes, every row once.
 *   [C2] ★ a product's Categories and Default category, an Items menu item's Category and the catalogue module's
 *        Categories list the shop's categories in tree order: between a category and any category under it there
 *        are only categories under the first; siblings by name.
 *   [C3] each choice keeps the full path of the category ("Fashion / Trousers / Jeans"), its state's mark after it.
 *   [C4] the batch's parent select and the field go through the one walk; the old walk is gone.
 *   [T1] no row of the shop's changed, and the reads reached no table this process holds no copy of
 *        (ProcessSeam::untouched()).
 *
 * Writes nothing of the shop's. A tree of the run's own (two top categories, one with two subcategories, one of those
 * with one of its own, named in every name table) is made in this process's own copies of the categories and their name
 * tables (harness ProcessSeam), so C2 and C3 always have subcategories to read beside the shop's; the reads are sealed.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/category-tree-order-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

CliSessionRow::watch();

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
$app->loadIdentity(new User(0));
$app->loadDocument();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');

$pass = 0;
$fail = 0;
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

/** A section that stops is one failure; the next section still runs. */
$stopped = static function (string $name, Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$name}] stopped: " . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

echo "Every category select lists the categories as a tree\n", str_repeat('=', 70), "\n";

// ── C1 ──────────────────────────────────────────────────────────────────────
echo "C1 the walk\n";
$row = static fn (int $id, int $parent, string $name): object => (object) ['id' => $id, 'parent_id' => $parent, 'name' => $name];
$names = static fn (array $rows): array => array_map(static fn (object $item): string => $item->name, $rows);
// As the categories list gives them: by parent, then by name.
$given = [$row(1, 0, 'Fashion'), $row(2, 0, 'Shoes'), $row(9, 77, 'Orphan'), $row(3, 1, 'Trousers'), $row(5, 1, 'Tshirts'), $row(4, 2, 'Boots'), $row(6, 3, 'Jeans'), $row(7, 8, 'Loop A'), $row(8, 7, 'Loop B')];
$check('[C1] each row followed by its subtree, siblings as given, an orphan where it stands, a cycle cut, every row once', $names(AlfaHelper::treeOrder(rows: $given)), ['Fashion', 'Trousers', 'Jeans', 'Tshirts', 'Shoes', 'Boots', 'Orphan', 'Loop A', 'Loop B']);
$check('[C1] no rows, no rows', AlfaHelper::treeOrder(rows: []), []);

// A tree of the run's own beside the shop's, in this process's copies of the categories and their name tables: the name
// tables are read before their copies are made. The reads are sealed from here.
$categoryNames = ProcessSeam::languageTables($db, 'alfa_categories');
ProcessSeam::engage($db, 'alfa_categories', ...array_keys($categoryNames));
ProcessSeam::seal();
$ownTag = bin2hex(random_bytes(3));
$own = static function (string $name, int $parent) use ($categoryNames, $ownTag): int {
    $id = ProcessSeam::insert('alfa_categories', ['parent_id' => $parent, 'state' => 1, 'modified' => gmdate('Y-m-d H:i:s')]);

    foreach ($categoryNames as $table => $columns) {
        $row = ['id_category' => $id, 'name' => 'CT ' . $name . ' ' . $ownTag];

        if (\in_array('alias', $columns, true)) {
            $row['alias'] = 'ct-' . strtolower($name) . '-' . $ownTag;
        }

        ProcessSeam::link($table, $row);
    }

    return $id;
};
$fashion = $own('Fashion', 0);
$trousers = $own('Trousers', $fashion);
$own('Jeans', $trousers);
$own('Tshirts', $fashion);
$own('Boots', $own('Shoes', 0));
echo "fixture ids: alfa_categories from {$fashion} (in this process's copies)\n";

// The tree, the shop's and the run's: id => parent, and each category's name in the language the fields read.
$query = $db->getQuery(true)->select($db->quoteName(['a.id', 'a.parent_id']))->from($db->quoteName('#__alfa_categories', 'a'));
MultilingualHelper::addMultilingualJoinToQuery(query: $query, mainAlias: 'a', mainPrimaryColumn: 'id', langTableBase: '#__alfa_categories', langPrimaryColumn: 'id_category', fields: ['name']);
$parentOf = [];
$nameOf = [];

foreach ($db->setQuery($query)->loadObjectList() ?: [] as $category) {
    $parentOf[(int) $category->id] = (int) $category->parent_id;
    $nameOf[(int) $category->id] = (string) $category->name;
}

/** Whether $ancestor is above $id in the tree. */
$isUnder = static function (int $id, int $ancestor) use ($parentOf): bool {
    $seen = [];

    for ($at = $parentOf[$id] ?? 0; $at > 0 && !isset($seen[$at]); $at = $parentOf[$at] ?? 0) {
        if ($at === $ancestor) {
            return true;
        }

        $seen[$at] = true;
    }

    return false;
};

/** The full path of a category, as the tree gives it. */
$pathOf = static function (int $id) use ($parentOf, $nameOf): string {
    $segments = [$nameOf[$id] ?? ''];
    $seen = [$id => true];

    for ($at = $parentOf[$id] ?? 0; $at > 0 && !isset($seen[$at]) && isset($nameOf[$at]); $at = $parentOf[$at] ?? 0) {
        array_unshift($segments, $nameOf[$at]);
        $seen[$at] = true;
    }

    return implode(' / ', $segments);
};

/**
 * The category choices of a form's field, as [id, text], in the field's order. A menu item's layout file is read from
 * its <metadata> root, as Joomla's menu item form reads it (com_menus ItemModel::preprocessForm()); a form file whole.
 */
$choices = static function (string $file, string $name, ?string $group = null, ?string $xpath = null): array {
    $form = new Form('category-tree-' . md5($file . $name));
    $form->loadFile($file, false, $xpath);
    $field = $form->getField($name, $group);

    if ($field === false) {
        throw new RuntimeException("{$file} has no field {$name}");
    }

    $options = (new ReflectionMethod($field, 'getOptions'))->invoke($field);
    $list = [];

    foreach ($options as $key => $option) {
        if (\is_string($key) && str_starts_with($key, 'cat-')) {
            $list[] = [(int) $option['value'], (string) $option['text']];
        }
    }

    return $list;
};

$fields = [
    'a product\'s Categories' => [JPATH_ADMINISTRATOR . '/components/com_alfa/forms/item.xml', 'categories', null, null],
    'a product\'s Default category' => [JPATH_ADMINISTRATOR . '/components/com_alfa/forms/item.xml', 'id_category_default', null, null],
    'an Items menu item\'s Category' => [JPATH_SITE . '/components/com_alfa/tmpl/items/default.xml', 'category_id', 'request', '/metadata'],
    'the catalogue module\'s Categories' => [JPATH_SITE . '/modules/mod_alfa_catalog/forms/tab.xml', 'categories', null, null],
];

// ── C2, C3 ──────────────────────────────────────────────────────────────────
echo "C2 the category selects\n";

foreach ($fields as $what => [$file, $name, $group, $xpath]) {
    if (!is_file($file)) {
        echo "  skip  {$what}: " . basename(\dirname($file)) . '/' . basename($file) . " is not installed\n";

        continue;
    }

    try {
        $list = $choices($file, $name, $group, $xpath);
        $check("[C2] {$what} lists categories", $list !== [], true);

        $at = [];

        foreach ($list as $index => [$id]) {
            $at[$id] = $index;
        }

        // Pre-order: between a category and one under it, only categories under the first.
        $outOfTree = [];

        foreach ($list as $index => [$id]) {
            $parent = $parentOf[$id] ?? 0;

            if ($parent > 0 && isset($at[$parent])) {
                for ($between = $at[$parent] + 1; $between < $index; $between++) {
                    if (!$isUnder($list[$between][0], $parent)) {
                        $outOfTree[] = $pathOf($list[$between][0]) . ' between ' . $pathOf($parent) . ' and ' . $pathOf($id);

                        break;
                    }
                }

                if ($at[$parent] > $index) {
                    $outOfTree[] = $pathOf($id) . ' before ' . $pathOf($parent);
                }
            }
        }

        $check("[C2] ★ {$what}: each category followed by its subcategories", \array_slice($outOfTree, 0, 3), []);

        // Siblings by name: each run of children of one parent, in the field's order, is sorted.
        $siblings = [];

        foreach ($list as [$id]) {
            $siblings[$parentOf[$id] ?? 0][] = $nameOf[$id] ?? '';
        }

        $unsorted = [];

        foreach ($siblings as $parent => $run) {
            $sorted = $run;
            usort($sorted, static fn (string $a, string $b): int => strcasecmp($a, $b));

            if (array_map('mb_strtolower', $sorted) !== array_map('mb_strtolower', $run)) {
                $unsorted[] = $parent;
            }
        }

        $check("[C2] {$what}: siblings by name", $unsorted, []);

        $pathless = [];

        foreach ($list as [$id, $text]) {
            $path = $pathOf($id);

            if ($text !== $path && !str_starts_with($text, $path . ' (')) {
                $pathless[] = $text . ' (want ' . $path . ')';
            }
        }

        $check("[C3] {$what}: every choice is the category's full path", \array_slice($pathless, 0, 3), []);
    } catch (Throwable $e) {
        $stopped($what, $e);
    }
}

// ── C4 ──────────────────────────────────────────────────────────────────────
echo "C4 one walk\n";
$fieldSource = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Field/CategoriesField.php');
$batchSource = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/layouts/batch/category_parent.php');
$helperSource = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Helper/AlfaHelper.php');
$check('[C4] the categories field orders its rows through AlfaHelper::treeOrder()', str_contains($fieldSource, 'AlfaHelper::treeOrder(rows: $categories)'), true);
$check('[C4] the batch\'s parent select too', str_contains($batchSource, 'AlfaHelper::treeOrder(rows: AlfaHelper::stampTreeRows('), true);
$check('[C4] the old walk (addHierarchyData) is gone', [str_contains($helperSource, 'function addHierarchyData'), str_contains($batchSource, 'addHierarchyData')], [false, false]);

// The reads are done: the seal ends.
ProcessSeam::unseal();
$check('[T1] no shop row was changed and no table of the shop\'s was reached: the run\'s tree was this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\ncategory tree order: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
