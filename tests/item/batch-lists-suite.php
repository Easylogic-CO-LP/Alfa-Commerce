<?php

/**
 * THE PRODUCTS LIST'S BATCH: CATEGORIES AND MANUFACTURERS ADDED, REMOVED OR REPLACED, A MAIN CATEGORY ALWAYS AMONG THEM.
 *
 * Products > Batch gives the checked products categories, and manufacturers, by an action (Add, as the dialog starts;
 * Remove; Replace), several at once, through one mechanism for both lists (ItemModel::BATCH_LISTS), and an optional
 * main category (empty: each product keeps its own); there is no main manufacturer. The action is said whenever a list
 * (or a main category) is sent: a batch never takes one meaning for another. A main category is always among
 * a product's categories: the batch adds it when it is missing, and a remove or a replace that would take a product's
 * main category away without a new one is refused before anything is written, naming the products. An archived or
 * trashed category a product has stays with it on a replace. Before, the batch put the categories in place of the
 * product's own and kept its main category, which could be one the product no longer had (ItemModel::batchCategory()).
 *
 *   [BC1] ★ Add: the categories are added, the main category kept
 *   [BC2] ★ Remove: the categories are taken away, the main category kept
 *   [BC3] ★ a Remove that takes the main category away with no new one: refused, naming the product and saying to
 *         choose a new main category, nothing written
 *   [BC4] ★ Replace with a new main category: the categories put in place, the archived one the product has kept
 *         (decision 18), the main category the new one
 *   [BC5] ★ a Replace that takes the main category away with no new one: refused, nothing written
 *   [BC6] ★ a main category alone: it becomes every product's main category and is added to the categories
 *   [BC7] ★ a product whose main category was outside its categories (the old batch's leftover): an Add puts it back
 *         among them
 *   [BC8] ★ a main category among the categories a Remove takes away: refused, nothing written
 *   [BC9] the values refused at their place: an action that is none of the three, a main category that is no id, one
 *         that does not exist, and an archived one a product does not have
 *   [BM1] ★ the manufacturers, by the same mechanism: Add adds them, Remove takes them away, Replace puts them in place
 *         of the ones the product has and keeps an archived manufacturer it has
 *   [BC10] ★ the REST API's batch (POST v1/alfa/items/batch) takes the same choices from the same model: a replace with
 *          a main category does what the dialog does, and the refused remove answers 422 at /batch/category_main
 *   [BC12] ★ over REST the action is required: categories, a main category or manufacturers sent without their
 *          action, or with another word, answer 422 at /batch/category_action or /batch/manufacturer_action with the
 *          sentence that names add, remove and replace, nothing written; each of the three actions is taken, for both
 *          lists
 *   [BC11] ★ the dialog: a section of the whole width each in the administrator template's markup (fieldset
 *          options-form, its legend), Categories, Manufacturers, Labels and Access in that order, Access with the users
 *          and the user groups side by side; the categories' action and the manufacturers' the same group of three
 *          buttons, Add chosen; the main category a select that starts on each product keeping its own
 *   [T1] ★ every table of the shop holds the rows it held, read on a second connection under the site's prefix, and
 *        no statement of the run named a table outside its prefix (IsolatedRun::refused())
 *
 * The suite runs whole on tables of its own (harness IsolatedRun, word zblst): the shop's configuration and catalogue
 * under the run's prefix with their rows, people's and orders' data empty. Its categories, manufacturers and products
 * (harness OwnProduct) are the run's, dropped at its end; the REST requests adopt the run (harness ApiCall).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/batch-lists-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
// The administrator's base, as Joomla's administrator boots: its templates are the ones the application's template is
// checked in (JPATH_THEMES; build 90, [BC11]: booted on the site's root, atum was looked for among the site's templates,
// "Could not find template atum", however the style was pinned).
define('JPATH_BASE', getcwd() . '/administrator');

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

if (!is_file(JPATH_BASE . '/includes/defines.php')) {
    fwrite(STDERR, "Run from the site's root.\n");
    exit(2);
}

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

use Alfa\Component\Alfa\Administrator\Service\BatchRefusedException;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (harness IsolatedRun). The shop's tables are read once more, on a
// connection of their own under the site's prefix, for [T1].
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zblst', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
// The administrator's default template style, which the batch dialog's layouts draw with ([BC11]; build 88: "Could not
// find template", the application's template never resolved). The process boots from the site's root, so the
// administrator's templates folder is named.
SiteTemplate::pin($app, themes: JPATH_ADMINISTRATOR . '/templates');
$app->loadDocument();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "The Products list's Batch: categories and manufacturers added, removed or replaced, the main category among them\n" . str_repeat('=', 70) . "\n";

$run = strtoupper(bin2hex(random_bytes(3)));
$default = MultilingualHelper::normaliseTag(tag: MultilingualHelper::getDefaultLanguageTag());
$superId = OwnShop::superUser($db, 'batch-lists');
$app->loadIdentity(new User($superId));

/** A category of the run's own, at the top, named in the default language. */
$category = static function (string $name, int $state = 1) use ($db, $default, $run): int {
    $row = (object) ['parent_id' => 0, 'state' => $state, 'modified' => gmdate('Y-m-d H:i:s')];
    $db->insertObject('#__alfa_categories', $row, 'id');
    $names = (object) ['id_category' => (int) $row->id, 'name' => $name . ' ' . $run, 'alias' => strtolower(str_replace(' ', '-', $name)) . '-' . strtolower($run)];
    $db->insertObject('#__alfa_categories_' . $default, $names);

    return (int) $row->id;
};

/** A manufacturer of the run's own, named in the default language. */
$maker = static function (string $name, int $state = 1) use ($db, $default, $run): int {
    $row = (object) ['state' => $state, 'modified' => gmdate('Y-m-d H:i:s')];
    $db->insertObject('#__alfa_manufacturers', $row, 'id');
    $names = (object) ['id_manufacturer' => (int) $row->id, 'name' => $name . ' ' . $run, 'alias' => strtolower(str_replace(' ', '-', $name)) . '-' . strtolower($run)];
    $db->insertObject('#__alfa_manufacturers_' . $default, $names);

    return (int) $row->id;
};

/** A product's manufacturers, sorted. */
$makersOf = static fn (int $id): array => array_map('intval', $db->setQuery('SELECT manufacturer_id FROM #__alfa_items_manufacturers WHERE item_id = ' . $id . ' ORDER BY manufacturer_id')->loadColumn() ?: []);

/** A product of the run's own with the categories given and the main category given (which may be outside them). */
$product = static function (string $tag, array $categories, int $main) use ($db, $run): int {
    $id = OwnProduct::make(db: $db, tag: $tag . $run);

    foreach ($categories as $categoryId) {
        $link = (object) ['item_id' => $id, 'category_id' => $categoryId];
        $db->insertObject('#__alfa_items_categories', $link);
    }

    $db->setQuery('UPDATE #__alfa_items SET id_category_default = ' . $main . ' WHERE id = ' . $id)->execute();

    return $id;
};

/** A product's categories, sorted, and its main category. */
$state = static function (int $id) use ($db): array {
    $categories = array_map('intval', $db->setQuery('SELECT category_id FROM #__alfa_items_categories WHERE item_id = ' . $id . ' ORDER BY category_id')->loadColumn() ?: []);

    return [$categories, (int) $db->setQuery('SELECT id_category_default FROM #__alfa_items WHERE id = ' . $id)->loadResult()];
};

$factory = $app->bootComponent('com_alfa')->getMVCFactory();

/** The list's Batch on these products, through the item model: whether it ran, each refusal at its pointer, the messages it said. */
$batch = static function (array $commands, array $ids) use ($factory, $app): array {
    $app->getMessageQueue(true);
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $done = (bool) $model->batch($commands, $ids, []);
    $error = $model->getError(null, false);
    $refusals = $error instanceof BatchRefusedException
        ? array_map(static fn ($refusal): string => $refusal->pointer . ' ' . $refusal->sentence, $error->refusals)
        : ($done ? [] : [(string) ($error instanceof \Throwable ? $error->getMessage() : $error)]);

    return ['done' => $done, 'refusals' => $refusals, 'said' => array_values(array_map(static fn (array $message): string => (string) $message['message'], $app->getMessageQueue(true)))];
};

$a = $category('Batch A');
$b = $category('Batch B');
$c = $category('Batch C');
$d = $category('Batch D');
$archived = $category('Batch Archived', 2);
$alsoArchived = $category('Batch Old', 2);
echo "fixture categories: A {$a}, B {$b}, C {$c}, D {$d}, archived {$archived}, {$alsoArchived}\n";

$sorted = static function (array $ids): array {
    sort($ids);

    return $ids;
};

// ── BC1 ─────────────────────────────────────────────────────────────────────
echo "\nBC1 Add\n";
$p1 = $product('BCa', [$a], $a);
$added = $batch(['category_action' => 'add', 'category_id' => [(string) $b]], [$p1]);
$check('[BC1] ★ Add: B added to A, the main category A kept', [$added['done'], $added['refusals'], $state($p1), $added['said']], [
    true, [], [$sorted([$a, $b]), $a], [Text::_('COM_ALFA_BATCH_CATEGORIES_ADDED')],
]);

// ── BC2 ─────────────────────────────────────────────────────────────────────
echo "BC2 Remove\n";
$p2 = $product('BCb', [$a, $b], $a);
$removed = $batch(['category_action' => 'remove', 'category_id' => [(string) $b]], [$p2]);
$check('[BC2] ★ Remove: B taken away, the main category A kept', [$removed['done'], $removed['refusals'], $state($p2), $removed['said']], [
    true, [], [[$a], $a], [Text::_('COM_ALFA_BATCH_CATEGORIES_REMOVED')],
]);

// ── BC3 ─────────────────────────────────────────────────────────────────────
echo "BC3 a Remove that takes the main category away\n";
$p3 = $product('BCc', [$a, $b], $a);
$name3 = (string) $db->setQuery('SELECT name FROM ' . $db->quoteName('#__alfa_items_' . $default) . ' WHERE id_item = ' . $p3)->loadResult();
$takesMain = $batch(['category_action' => 'remove', 'category_id' => [(string) $a]], [$p3]);
$check('[BC3] ★ refused at /batch/category_main, naming the product and saying to choose a new main category; nothing written', [
    $takesMain['done'], $takesMain['refusals'], $state($p3),
], [false, ['/batch/category_main ' . Text::sprintf('COM_ALFA_BATCH_CATEGORY_MAIN_TAKEN', $name3 . ' (' . $p3 . ')')], [$sorted([$a, $b]), $a]]);

// ── BC4 ─────────────────────────────────────────────────────────────────────
echo "BC4 Replace with a new main category\n";
$p4 = $product('BCd', [$a, $archived], $a);
$replaced = $batch(['category_action' => 'replace', 'category_id' => [(string) $c], 'category_main' => (string) $c], [$p4]);
$check('[BC4] ★ Replace: C put in place of A, the archived category kept (decision 18), the main category C', [
    $replaced['done'], $replaced['refusals'], $state($p4), $replaced['said'],
], [true, [], [$sorted([$c, $archived]), $c], [Text::_('COM_ALFA_BATCH_CATEGORIES_REPLACED'), Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_SET')]]);

// ── BC5 ─────────────────────────────────────────────────────────────────────
echo "BC5 a Replace that takes the main category away\n";
$p5 = $product('BCe', [$a, $b], $a);
$replaceTakes = $batch(['category_action' => 'replace', 'category_id' => [(string) $c]], [$p5]);
$check('[BC5] ★ refused at /batch/category_main, nothing written', [$replaceTakes['done'], \count($replaceTakes['refusals']), str_starts_with($replaceTakes['refusals'][0] ?? '', '/batch/category_main '), $state($p5)], [
    false, 1, true, [$sorted([$a, $b]), $a],
]);

// ── BC6 ─────────────────────────────────────────────────────────────────────
echo "BC6 a main category alone\n";
$p6 = $product('BCf', [$a], $a);
$p6b = $product('BCg', [$b, $d], $b);
$mainOnly = $batch(['category_action' => 'add', 'category_main' => (string) $d], [$p6, $p6b]);
$check('[BC6] ★ D the main category of both products, added to the one without it', [$mainOnly['done'], $mainOnly['refusals'], $state($p6), $state($p6b), $mainOnly['said']], [
    true, [], [$sorted([$a, $d]), $d], [$sorted([$b, $d]), $d], [Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_SET')],
]);

// ── BC7 ─────────────────────────────────────────────────────────────────────
echo "BC7 a main category left outside the categories\n";
$p7 = $product('BCh', [$a], $c);
$repaired = $batch(['category_action' => 'add', 'category_id' => [(string) $b]], [$p7]);
$check('[BC7] ★ an Add puts the main category C back among the product\'s categories', [$repaired['done'], $state($p7)], [true, [$sorted([$a, $b, $c]), $c]]);

// ── BC8 ─────────────────────────────────────────────────────────────────────
echo "BC8 the main category among those removed\n";
$p8 = $product('BCi', [$a, $b], $a);
$mainRemoved = $batch(['category_action' => 'remove', 'category_id' => [(string) $b], 'category_main' => (string) $b], [$p8]);
$check('[BC8] ★ refused at /batch/category_main, nothing written', [$mainRemoved['done'], $mainRemoved['refusals'], $state($p8)], [
    false, ['/batch/category_main ' . Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_REMOVED')], [$sorted([$a, $b]), $a],
]);

// ── BC9 ─────────────────────────────────────────────────────────────────────
echo "BC9 the values refused at their place\n";
$p9 = $product('BCj', [$a], $a);
$pointers = static fn (array $answer): array => array_map(static fn (string $line): string => (string) strtok($line, ' '), $answer['refusals']);
$check('[BC9] an action, a main category that is no id, one that does not exist, an archived one the product does not have: each refused at its place, nothing written', [
    $pointers($batch(['category_action' => 'move', 'category_id' => [(string) $b]], [$p9])),
    $pointers($batch(['category_action' => 'add', 'category_main' => 'first'], [$p9])),
    $pointers($batch(['category_action' => 'add', 'category_main' => (string) ($alsoArchived + 100000)], [$p9])),
    $pointers($batch(['category_action' => 'add', 'category_main' => (string) $alsoArchived], [$p9])),
    $state($p9),
], [['/batch/category_action'], ['/batch/category_main'], ['/batch/category_main'], ['/batch/category_main'], [[$a], $a]]);

// ── BM1 ─────────────────────────────────────────────────────────────────────
echo "BM1 the manufacturers\n";
$m1 = $maker('Batch Maker One');
$m2 = $maker('Batch Maker Two');
$m3 = $maker('Batch Maker Three');
$mOld = $maker('Batch Maker Old', 2);
$pm = $product('BMa', [$a], $a);
$db->setQuery('INSERT INTO #__alfa_items_manufacturers (item_id, manufacturer_id) VALUES (' . $pm . ', ' . $m1 . '), (' . $pm . ', ' . $mOld . ')')->execute();
$makersAdded = $batch(['manufacturer_action' => 'add', 'manufacturer_id' => [(string) $m2]], [$pm]);
$afterAdd = $makersOf($pm);
$makersRemoved = $batch(['manufacturer_action' => 'remove', 'manufacturer_id' => [(string) $m1]], [$pm]);
$afterRemove = $makersOf($pm);
$makersReplaced = $batch(['manufacturer_action' => 'replace', 'manufacturer_id' => [(string) $m3]], [$pm]);
$check('[BM1] ★ the manufacturers by the same mechanism: Two added, One removed, Three put in place of Two, the archived one kept; the categories untouched', [
    [$makersAdded['done'], $afterAdd, $makersAdded['said']],
    [$makersRemoved['done'], $afterRemove, $makersRemoved['said']],
    [$makersReplaced['done'], $makersOf($pm), $makersReplaced['said']],
    $state($pm),
], [
    [true, $sorted([$m1, $m2, $mOld]), [Text::_('COM_ALFA_BATCH_MANUFACTURERS_ADDED')]],
    [true, $sorted([$m2, $mOld]), [Text::_('COM_ALFA_BATCH_MANUFACTURERS_REMOVED')]],
    [true, $sorted([$m3, $mOld]), [Text::_('COM_ALFA_BATCH_MANUFACTURERS_REPLACED')]],
    [[$a], $a],
]);

// ── BC10 ────────────────────────────────────────────────────────────────────
echo "BC10 the REST API's batch\n";
$api = ApiCall::open($db, (string) $app->get('secret'));
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
$p10 = $product('BCk', [$a, $archived], $a);
$p10b = $product('BCl', [$a, $b], $a);
$byRest = $api->request('POST', 'v1/alfa/items/batch', ['cid' => [$p10], 'batch' => ['category_action' => 'replace', 'category_id' => [$c], 'category_main' => $c]], raw: true);
$refusedByRest = $api->request('POST', 'v1/alfa/items/batch', ['cid' => [$p10b], 'batch' => ['category_action' => 'remove', 'category_id' => [$a]]], raw: true);
$check('[BC10] ★ a replace with a main category over REST does what the dialog does; the remove that takes the main category away answers 422 at /batch/category_main, nothing written', [
    $byRest['status'], $errors($byRest), $state($p10), $errors($refusedByRest), $state($p10b),
], [200, [], [$sorted([$c, $archived]), $c], ['422 /batch/category_main'], [$sorted([$a, $b]), $a]]);

// ── BC12 ────────────────────────────────────────────────────────────────────
echo "BC12 the action is required over REST\n";
$p12 = $product('BCm', [$a], $a);
$db->setQuery('INSERT INTO #__alfa_items_manufacturers (item_id, manufacturer_id) VALUES (' . $p12 . ', ' . $m1 . ')')->execute();
$rest = static fn (array $fields) => $api->request('POST', 'v1/alfa/items/batch', ['cid' => [$p12], 'batch' => $fields], raw: true);
// Whether each error's sentence names the three actions, as the refusal's sentence says them.
$namesActions = static fn (array $answer): array => array_map(
    static fn (array $error): bool => str_contains((string) ($error['title'] ?? ''), 'add, remove or replace'),
    (array) ($answer['json']['errors'] ?? []),
);
$noAction = $rest(['category_id' => [$b]]);
$check('[BC12] ★ categories, a main category or manufacturers without their action, or with another word: 422 at the action, the sentence naming add, remove and replace; nothing written', [
    $errors($noAction), $namesActions($noAction),
    $errors($rest(['category_main' => $d])),
    $errors($rest(['manufacturer_id' => [$m2]])),
    $errors($rest(['category_action' => 'set', 'category_id' => [$b]])),
    $errors($rest(['manufacturer_action' => 'move', 'manufacturer_id' => [$m2]])),
    $state($p12), $makersOf($p12),
], [
    ['422 /batch/category_action'], [true],
    ['422 /batch/category_action'],
    ['422 /batch/manufacturer_action'],
    ['422 /batch/category_action'],
    ['422 /batch/manufacturer_action'],
    [[$a], $a], [$m1],
]);
$taken = [];

foreach (['add' => [$b], 'remove' => [$b], 'replace' => [$c]] as $action => $listed) {
    $answer = $rest(['category_action' => $action, 'category_id' => $listed, 'category_main' => $action === 'replace' ? $c : '', 'manufacturer_action' => $action, 'manufacturer_id' => $action === 'replace' ? [$m3] : [$m2]]);
    $taken[$action] = [$answer['status'], $errors($answer), $state($p12), $makersOf($p12)];
}

$check('[BC12] ★ each action taken over REST, for the categories and the manufacturers alike', $taken, [
    'add' => [200, [], [$sorted([$a, $b]), $a], $sorted([$m1, $m2])],
    'remove' => [200, [], [[$a], $a], [$m1]],
    'replace' => [200, [], [[$c], $c], [$m3]],
]);

// ── BC11 ────────────────────────────────────────────────────────────────────
echo "BC11 the dialog\n";
$body = (static function (): string {
    ob_start();
    include JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/items/default_batch_body.php';

    return (string) ob_get_clean();
})();
preg_match_all('~<fieldset class="options-form">\s*<legend>([^<]*)</legend>~', $body, $legends);
$access = (string) strstr($body, Text::_('COM_ALFA_BATCH_SECTION_ACCESS'));
$categories = LayoutHelper::render('batch.categories', null, '', ['component' => 'com_alfa', 'client' => 1]);
$manufacturers = LayoutHelper::render('batch.manufacturers', null, '', ['component' => 'com_alfa', 'client' => 1]);
$buttons = static function (string $html, string $field): array {
    preg_match_all('~<input class="btn-check" type="radio" id="[a-z-]+\d" name="batch\[' . $field . '\]"\s+value="([a-z]+)"( checked)?~', $html, $found, PREG_SET_ORDER);

    return array_map(static fn (array $one): array => [$one[1], ($one[2] ?? '') !== ''], $found);
};
$check('[BC11] ★ four sections of the whole width in order, Access with users and user groups side by side; the categories\' and the manufacturers\' action the same three buttons, Add chosen; the main category starting on each product\'s own', [
    array_map('trim', $legends[1]),
    substr_count($access, 'class="form-group col-md-6"'),
    [$buttons($categories, 'category_action'), $buttons($manufacturers, 'manufacturer_action')],
    preg_match('~<select[^>]+name="batch\[category_main\]"[^>]*>\s*<option value="" selected="selected">' . preg_quote(Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_KEEP'), '~') . '</option>~', $categories) === 1,
    str_contains($categories, 'name="batch[category_id][]"'),
], [
    [Text::_('COM_ALFA_BATCH_SECTION_CATEGORIES'), Text::_('COM_ALFA_BATCH_SECTION_MANUFACTURERS'), Text::_('COM_ALFA_BATCH_SECTION_LABELS'), Text::_('COM_ALFA_BATCH_SECTION_ACCESS')],
    2,
    [[['add', true], ['remove', false], ['replace', false]], [['add', true], ['remove', false], ['replace', false]]],
    true,
    true,
]);

// ── T1 ──────────────────────────────────────────────────────────────────────
echo "\nT1 the shop\n";
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] ★ every table of the shop holds exactly the rows it held (' . \count($before) . ' read on a second connection under the site\'s prefix), and none was made' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] ★ no statement of the run named a table outside its prefix', IsolatedRun::refused(), []);

echo "\nbatch lists: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
