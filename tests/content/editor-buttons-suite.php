<?php

/**
 * THE EDITOR BUTTON: WHAT ITS WINDOW OFFERS AND PUTS IN A TEXT, FOR THE SCREEN THE EDITOR WRITES ON.
 *
 * Alfa Commerce's system plugin sets up one button, Alfa Commerce, on the administrator's editors (EditorButtons). It
 * opens one window (EditorWindow) with a tab per kind of thing a text can hold: Products (a product's Link, Card or
 * Parts), Categories (cards, subcategories, products, path or a link, with filters), Manufacturers (cards, products
 * with filters, or a link) and Fields ({afield 3}, only where a field variable means something). What a choice puts is written by the window's script into "Will put in the text:";
 * the script's own output is proven by tests/content/editor-window-output.test.mjs (node). Every arm here runs the real
 * path: the button as the editor asks it, and the window's pages rendered by their views from a request.
 *
 *   [EB1] ★ one button on every editor of the administrator, opening the window, as a page in Joomla's dialog (its
 *         options popupType iframe, read by the editors from the Button's own options), on its Products tab for that
 *         editor and screen; the tabs Products, Categories and Manufacturers on every screen; the Fields tab only on a
 *         product's, a page section's, a category's, a manufacturer's and an article's screen, opening there on the
 *         product's own fields, each page's product, or the products to choose.
 *   [EB2] the button is left out where the editor's field leaves it out by its name, and for a user without access to
 *         Alfa Commerce.
 *   [EB3] ★ the Products tab: each row carries the product's number, name and plain address in its main category;
 *         Link and Card per product and per published combination, radios of the page's one pick, each combination
 *         with its values by field (the choice its page opens on, sel[]); the bar at the foot with the Link panel
 *         (words required, title, New tab a switcher) and the Card panel (Picture, Name, SKU, Price, Button and Links
 *         to the product, all ticked); the tabs and the Will put line; its search keeps the window; a form's product
 *         field still picks a product with no window.
 *   [EB4] ★ the Fields tab on a product's own texts: "Product: this product (its name)", {afield 3} with no item=, the
 *         three outputs per field (carried by its row, Show choosing one in the bar: Name and values, Values only,
 *         Name only), a column of its values, a field without one printing nothing; a new product.
 *   [EB5] ★ in a page section: "the product of each page", Choose one product instead, the products to choose from,
 *         and after a choice the product's name, item=, its values, Change product and Back to each page's product.
 *   [EB6] ★ in an article, a category's or a manufacturer's text: "Product: none yet", the product list, and after a
 *         choice the name, Change product and the variable with item= and its values; the line's example is one of the
 *         product's own fields with its real number; the line is no alert (Atum colours a link in an alert as its
 *         text); a draft chosen says its fields print nothing until it is published.
 *   [EB7] ★ the Categories tab: All products first, then the categories, each with its Filters page; the settings in
 *         the bar: Show a segmented row, Picture and Product count, How many, Link after them a switcher, the sorts;
 *         All products a link only where the shop has a page of all its products.
 *   [EB8] ★ the Filters page of a category: its manufacturers, the fields its filters offer with their values, new,
 *         featured, and the prices only where the shop shows them, each with the key the category's page reads; the
 *         Filters page of all the products: every field the filters can use.
 *   [EB9] ★ a filtered address loads filtered on the server: the storefront's products list, built from a fresh
 *         request of the address the window writes, reads the filters and lists the matching products alone.
 *   [EB10] ★ a stored link is shown as the page's address: Joomla's System SEF plugin rewrites the escaped plain
 *         address on the site, the title, the new tab and the words kept, and the site's router reads it back to the
 *         product, a combination's product with its choice (sel[]) as the product page reads it, the category and its
 *         filters, and the manufacturer.
 *   [EB11] ★ the Manufacturers tab: the manufacturers with the list's search, each ticked by its number with its name
 *         and its Filters page; Show: Card, Products, Link; Logo and Name ticked; How many, Link after them on and the
 *         sorts; Filters for Its products only, the manufacturer's page reading no filter;
 *         its search keeps the window. A manufacturer's Filters page: Its products alone, no manufacturers, the fields
 *         its products carry with their values, new, featured, and the prices only where the shop shows them. The tab
 *         asks the permission of the Manufacturers list: a user without it has every other tab and not this one.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: two published categories, four products of this run's own (one with a published and an unpublished
 * variant, one in the second category) and a draft, two manufacturers (the first making two products, the second the other two),
 * and informational choice fields scoped to the categories,
 * Colour and Finish offered by the filters, Size not, and a field the variants are made of; all written inside the
 * fixture transaction and rolled back. Nothing survives the run and no shop stock is read or moved. The user is the
 * first Super User.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/editor-buttons-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\EditorButtons;
use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\FilterChoices;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Administrator\Service\Projection\ItemFieldValueProjection;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Helper\VariantHelper;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Joomla\CMS\Editor\Button\Button;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
MailOff::engage();

// The modals render here as an administrator page draws them, asking the application for its template; a suite runs
// from the site docroot, where the administrator's template is not among the installed templates, so an installed one
// is pinned, as the suites that already draw the administrator's layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

if (!PluginHelper::isEnabled('system', 'alfasync')) {
    fwrite(STDERR, "System - Alfa Commerce (plg_system_alfasync) is not installed and enabled on this site.\n");
    exit(2);
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

// An identity, as an administrator page has one: the first Super User.
$app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById((int) $db->setQuery(
    "SELECT m.user_id FROM `{$p}user_usergroup_map` m INNER JOIN `{$p}users` u ON u.id = m.user_id"
    . ' WHERE m.group_id = 8 AND u.block = 0 ORDER BY m.user_id LIMIT 1',
)->loadResult()));

$pass = 0;
$fail = 0;
$finished = false;

// A run that ends before its last line (a redirect closes the application, a fatal error) says so as its last line,
// so it is never read as a pass.
register_shutdown_function(static function (): void {
    global $pass, $fail, $finished;

    if (!$finished) {
        echo "\neditor button: STOPPED before its end, after {$pass} passed and {$fail} failed\n";
    }
});

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
}

echo "The editor button and its window\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

/** The request of a screen: what the input says, everything else of an earlier arm gone. */
$onScreen = static function (array $request) use ($app): void {
    $input = $app->getInput();

    foreach (['option', 'view', 'layout', 'tmpl', 'modal', 'id', 'context', 'item', 'fields', 'filters', 'editor', 'filter', 'list'] as $name) {
        $input->set($name, null);
    }

    foreach ($request as $name => $value) {
        $input->set($name, $value);
    }
};

/** A page of the window as its view renders it from the request: its HTML, and the view, or the failure. */
$modal = static function (string $name, array $request) use ($app, $onScreen): array {
    $onScreen(['option' => 'com_alfa', 'view' => strtolower($name), 'layout' => 'modal', 'tmpl' => 'component', 'modal' => 1] + $request);
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();

    try {
        $view = $factory->createView($name, 'Administrator', 'Html', ['base_path' => JPATH_ADMINISTRATOR . '/components/com_alfa', 'option' => 'com_alfa']);
        $view->setModel($factory->createModel($name, 'Administrator'), true);
        $view->setLayout('modal');
        $view->setDocument($app->getDocument());
        ob_start();

        try {
            $view->display();
        } finally {
            $html = (string) ob_get_clean();
        }

        return ['html' => $html, 'view' => $view, 'error' => null];
    } catch (Throwable $e) {
        return ['html' => '', 'view' => null, 'error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()];
    }
};

/** The Alfa Commerce button as it is built for an editor on the screen of the request, or null where it is not offered. */
$buttonFor = static function (string $editor, array $disabled = []): ?Button {
    return (new ReflectionMethod(EditorButtons::class, 'button'))->invoke(null, $editor, $disabled);
};

/** The query of an address, decoded as a browser reads an attribute. */
$queryOf = static function (string $href): array {
    parse_str((string) parse_url(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_QUERY), $query);

    return $query;
};

/** Every element of a page that carries an attribute: its attributes, decoded, name => value. */
$elements = static function (string $html, string $marker): array {
    preg_match_all('/<[a-z]+\b[^>]*\s' . preg_quote($marker, '/') . '(?=[\s=>\/])[^>]*>/i', $html, $tags);
    $out = [];

    foreach ($tags[0] as $tag) {
        preg_match_all('/\s([a-zA-Z][-a-zA-Z0-9_:]*)(?:="([^"]*)")?/', $tag, $pairs, PREG_SET_ORDER);
        $attributes = [];

        foreach ($pairs as $pair) {
            $attributes[$pair[1]] = html_entity_decode($pair[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $out[] = $attributes;
    }

    return $out;
};

/** The window's tabs on a page: the tab => [whether it is the page's, the query of its address]. */
$tabsOf = static function (string $html) use ($elements, $queryOf): array {
    $out = [];

    foreach ($elements($html, 'data-ew-tab') as $tab) {
        $out[$tab['data-ew-tab']] = [isset($tab['aria-current']), $queryOf($tab['href'] ?? '')];
    }

    return $out;
};

/** The line that says whose fields these are: its words, and the queries of its buttons, or null where there is none. */
$productLine = static function (string $html) use ($queryOf): ?array {
    if (preg_match('/<(div|p)\b[^>]*\sdata-ew-product-line[^>]*>(.*?)<\/\1>/s', $html, $line) !== 1) {
        return null;
    }

    preg_match_all('/href="([^"]*)"/', $line[2], $hrefs);

    return [
        'text' => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($line[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
        'links' => array_map($queryOf, $hrefs[1]),
    ];
};

/** A line's words hold a text, the tags of the text left out (a name in <strong>). */
$says = static fn (?array $line, string $text): bool => $line !== null && str_contains($line['text'], trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

/** A link's view, layout, product, fields step, screen and editor. */
$step = static fn (array $query): array => [
    $query['view'] ?? '', $query['layout'] ?? '', (int) ($query['item'] ?? 0), (int) ($query['fields'] ?? 0), $query['context'] ?? '', $query['editor'] ?? '',
];

/** The Fields tab's rows: the field => its three variables (Name and values, Values only, Name only, carried by the row
 *  for Show), and the words of its values column (null without). */
$fieldRows = static function (string $html) use ($elements): array {
    preg_match_all('/<tr\b[^>]*\sdata-ew-field="(\d+)"[^>]*>(.*?)<\/tr>/s', $html, $rows, PREG_SET_ORDER);
    $out = [];

    foreach ($rows as $row) {
        $cell = preg_match('/<td\b[^>]*\sdata-ew-values[^>]*>(.*?)<\/td>/s', $row[2], $values) === 1
            ? trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($values[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
            : null;
        $outputs = (array) json_decode((string) ($elements($row[0], 'data-ew-field')[0]['data-ew-outputs'] ?? '{}'), true);
        $out[(int) $row[1]] = [[$outputs['both'] ?? null, $outputs['value'] ?? null, $outputs['label'] ?? null], $cell];
    }

    ksort($out);

    return $out;
};

/** The three variables of a field, with item= for a product chosen. */
$fieldOutputs = static fn (int $fieldId, int $itemId = 0): array => array_map(
    static fn (string $show): string => '{afield ' . $fieldId . ($show !== '' ? ' show=' . $show : '') . ($itemId > 0 ? ' item=' . $itemId : '') . '}',
    ['', 'value', 'label'],
);

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'EB' . $run);
$superUser = $app->getIdentity();
$fx->begin();

try {
    $category = $fx->category(state: 1);
    $elsewhere = $fx->category(state: 1);
    $own = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category, 'featured' => 1]);
    $other = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $colour = $fx->choiceField(values: ['Red', 'Blue & Grey'], categoryId: $category);
    $size = $fx->choiceField(values: ['XL'], categoryId: $category);
    $finish = $fx->choiceField(values: ['Matte'], categoryId: $elsewhere);
    $colourId = (int) $colour['field_id'];
    $sizeId = (int) $size['field_id'];
    $finishId = (int) $finish['field_id'];

    // Colour and Finish are offered by the shop's filters, Size is not.
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET ' . $db->quoteName('informational') . ' = 1'
        . ' WHERE ' . $db->quoteName('id') . ' IN (' . $colourId . ', ' . $sizeId . ', ' . $finishId . ')',
    )->execute();
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET ' . $db->quoteName('filterable') . ' = 1'
        . ' WHERE ' . $db->quoteName('id') . ' IN (' . $colourId . ', ' . $finishId . ')',
    )->execute();

    $carry = static function (int $itemId, array $valueIds) use ($db): void {
        foreach (array_values($valueIds) as $ordering => $valueId) {
            $db->setQuery(
                'INSERT INTO ' . $db->quoteName('#__alfa_item_info_values') . ' (' . implode(', ', $db->quoteName(['item_id', 'value_id', 'ordering'])) . ')'
                . ' VALUES (' . $itemId . ', ' . (int) $valueId . ', ' . $ordering . ')',
            )->execute();
        }
    };

    // The own product lists Blue & Grey before Red: the column keeps the product's order.
    $carry($own, [$colour['values']['Blue & Grey'], $colour['values']['Red']]);
    $carry($other, [$colour['values']['Red'], $size['values']['XL']]);

    $tone = $fx->choiceField(values: ['Grey', 'Olive'], categoryId: $category);
    $variants = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category, 'sku' => 'eb-' . $run . '-multi']);
    $grey = $fx->combination(itemId: $variants, columns: ['state' => 1, 'sku' => 'EB-' . $run . '-GRY']);
    $olive = $fx->combination(itemId: $variants, columns: ['state' => 0, 'sku' => 'EB-' . $run . '-OLV']);
    $fx->linkValues(combinationId: $grey, valueIds: [$tone['values']['Grey']]);
    $fx->linkValues(combinationId: $olive, valueIds: [$tone['values']['Olive']]);
    $toneId = (int) $tone['field_id'];

    $apart = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $elsewhere]);
    $carry($apart, [$finish['values']['Matte']]);

    // A draft: its variables print nothing until it is published.
    $draft = $fx->item(columns: ['state' => 0, 'manage_stock' => 0, 'id_category_default' => $category]);
    $carry($draft, [$colour['values']['Red']]);

    // Two manufacturers: the first makes the own product and the variants, the second the other one and the product
    // of the other category.
    $now = gmdate('Y-m-d H:i:s');
    $makers = [];

    foreach (['one', 'two'] as $label) {
        $row = (object) ['state' => 1, 'modified' => $now];
        $db->insertObject('#__alfa_manufacturers', $row, 'id');
        $makers[$label] = (int) $row->id;

        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_manufacturers\\_%'")->loadColumn() as $table) {
            if (preg_match('/^' . preg_quote($p, '/') . 'alfa_manufacturers_[a-z]{2,3}_[a-z]{2,3}$/', $table) !== 1) {
                continue;
            }

            $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();
            $named = (object) ['id_manufacturer' => $row->id, 'name' => 'EB maker ' . $label . ' ' . $run];

            if (\in_array('alias', $columns, true)) {
                $named->alias = 'eb-' . $row->id . '-' . $run;
            }

            $db->insertObject($table, $named);
        }
    }

    foreach ([[$own, 'one'], [$variants, 'one'], [$other, 'two'], [$apart, 'two']] as [$itemId, $label]) {
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__alfa_items_manufacturers') . ' (' . implode(', ', $db->quoteName(['item_id', 'manufacturer_id'])) . ')'
            . ' VALUES (' . $itemId . ', ' . $makers[$label] . ')',
        )->execute();
    }

    // The filters read the field values from their index, as a product's save leaves it.
    (new ItemFieldValueProjection())->syncItems([$own, $other, $variants, $apart]);

    $runProducts = [$own, $other, $variants, $apart];
    $mine = ['filter' => ['search' => strtolower('EB' . $run)]];
    $editor = 'jform_articletext';
    $ownName = ItemModel::nameForStaff(itemId: $own);
    $otherName = ItemModel::nameForStaff(itemId: $other);
    $screens = [
        'product' => ['option' => 'com_alfa', 'view' => 'item', 'layout' => 'edit', 'id' => $own],
        'section' => ['option' => 'com_alfa', 'view' => 'pagesection', 'layout' => 'edit', 'id' => 0],
        'article' => ['option' => 'com_content', 'view' => 'article', 'layout' => 'edit', 'id' => 1],
        'category' => ['option' => 'com_alfa', 'view' => 'category', 'layout' => 'edit', 'id' => $category],
        'manufacturer' => ['option' => 'com_alfa', 'view' => 'manufacturer', 'layout' => 'edit', 'id' => 0],
        'module' => ['option' => 'com_modules', 'view' => 'module', 'layout' => 'edit', 'id' => 1],
    ];

    // [EB1] One button, its window's tabs per screen.
    $buttons = [];
    $tabs = [];
    $fieldsStart = [];

    foreach ($screens as $screen => $request) {
        $onScreen($request);
        $button = $buttonFor($editor);
        $buttons[$screen] = $button === null ? null : [
            $button->getButtonName(), $button->get('action'), $button->get('text'), $step($queryOf((string) $button->get('link'))),
            $button->getOptions(),
        ];
        $window = new EditorWindow(screen: $request['option'] . '.' . $request['view'], editor: $editor, ownItem: $screen === 'product' ? $own : 0);
        $tabs[$screen] = array_keys($window->tabs(user: $superUser));
        $fieldsStart[$screen] = $window->takesFields() ? $step($queryOf($window->fieldsStart())) : null;
    }

    $products = static fn (string $context, int $item = 0): array => ['items', 'modal', $item, 0, $context, $editor];
    // The dialog's options are the Button's own (getOptions()): Joomla's editors read them only from there, and without
    // popupType iframe the dialog opens inline, an empty box, instead of the window's page.
    $dialog = ['popupType' => 'iframe', 'textHeader' => Text::_('COM_ALFA_EDITOR_BUTTON'), 'iconHeader' => 'icon-cube'];
    check(
        '[EB1] ★ one button, Alfa Commerce, on every editor of the administrator, opening the window on its Products tab for that editor and screen, as a page in Joomla\'s dialog',
        $buttons,
        [
            'product' => [EditorButtons::NAME, EditorButtons::ACTION, Text::_('COM_ALFA_EDITOR_BUTTON'), $products('com_alfa.item', $own), $dialog],
            'section' => [EditorButtons::NAME, EditorButtons::ACTION, Text::_('COM_ALFA_EDITOR_BUTTON'), $products('com_alfa.pagesection'), $dialog],
            'article' => [EditorButtons::NAME, EditorButtons::ACTION, Text::_('COM_ALFA_EDITOR_BUTTON'), $products('com_content.article'), $dialog],
            'category' => [EditorButtons::NAME, EditorButtons::ACTION, Text::_('COM_ALFA_EDITOR_BUTTON'), $products('com_alfa.category'), $dialog],
            'manufacturer' => [EditorButtons::NAME, EditorButtons::ACTION, Text::_('COM_ALFA_EDITOR_BUTTON'), $products('com_alfa.manufacturer'), $dialog],
            'module' => [EditorButtons::NAME, EditorButtons::ACTION, Text::_('COM_ALFA_EDITOR_BUTTON'), $products('com_modules.module'), $dialog],
        ],
    );
    check(
        '[EB1] ★ the Fields tab only where a field variable means something: a product, a page section, a category, a manufacturer, an article',
        $tabs,
        [
            'product' => ['products', 'categories', 'manufacturers', 'fields'], 'section' => ['products', 'categories', 'manufacturers', 'fields'],
            'article' => ['products', 'categories', 'manufacturers', 'fields'], 'category' => ['products', 'categories', 'manufacturers', 'fields'],
            'manufacturer' => ['products', 'categories', 'manufacturers', 'fields'], 'module' => ['products', 'categories', 'manufacturers'],
        ],
    );
    check(
        '[EB1] ★ the Fields tab opens on a product\'s own fields, in a page section on each page\'s product, elsewhere on the products to choose from',
        $fieldsStart,
        [
            'product' => ['itemfields', 'modal', $own, 0, 'com_alfa.item', $editor],
            'section' => ['itemfields', 'modal', 0, 0, 'com_alfa.pagesection', $editor],
            'article' => ['items', 'modal', 0, 1, 'com_content.article', $editor],
            'category' => ['items', 'modal', 0, 1, 'com_alfa.category', $editor],
            'manufacturer' => ['items', 'modal', 0, 1, 'com_alfa.manufacturer', $editor],
            'module' => null,
        ],
    );

    // [EB2] Who is offered it.
    $onScreen($screens['article']);
    $app->loadIdentity(new User());
    $guest = $buttonFor($editor);
    $app->loadIdentity($superUser);
    check(
        '[EB2] the button the editor\'s field leaves out by its name is not offered, nor to a user without access to Alfa Commerce; the old names leave it be',
        [$buttonFor($editor, [EditorButtons::NAME]), $guest, $buttonFor($editor, ['alfafield', 'alfaitem']) !== null],
        [null, null, true],
    );

    // [EB3] The Products tab.
    $productsTab = $modal('Items', ['context' => 'com_content.article', 'editor' => $editor, 'filter' => ['search' => 'id:' . $own]]);
    check('[EB3] fixture: the Products tab draws in this process', $productsTab['error'], null);
    $rows = $elements($productsTab['html'], 'data-ew-product');
    check(
        '[EB3] ★ a product\'s row carries its number, its name and its page\'s plain address in its main category',
        array_map(static fn (array $row): array => [(int) $row['data-ew-id'], $row['data-ew-name'], $row['data-ew-href']], $rows),
        [[$own, $ownName, 'index.php?option=com_alfa&view=item&id=' . $own . '&category_id=' . $category]],
    );
    check(
        '[EB3] ★ each row offers Link and Card, radios of the page\'s one pick; the window has the tabs, Products the page\'s, the bar and the line Will put in the text',
        [
            array_map(static fn (array $pick): array => [$pick['data-ew-action'], $pick['type'] ?? '', $pick['name'] ?? '', $pick['class'] ?? ''], $elements($productsTab['html'], 'data-ew-action')),
            array_map(static fn (array $tab): bool => $tab[0], $tabsOf($productsTab['html'])),
            str_contains($productsTab['html'], Text::_('COM_ALFA_EDITOR_WINDOW_WILL_PUT')),
            [\count($elements($productsTab['html'], 'data-ew-bar')), \count($elements($productsTab['html'], 'data-ew-insert'))],
            [
                $app->getDocument()->getWebAssetManager()->isAssetActive('script', 'com_alfa.editor-window'),
                $app->getDocument()->getWebAssetManager()->isAssetActive('style', 'com_alfa.editor-window'),
            ],
        ],
        [
            [['link', 'radio', 'ew-pick', 'btn-check'], ['card', 'radio', 'ew-pick', 'btn-check']],
            ['products' => true, 'categories' => false, 'manufacturers' => false, 'fields' => false],
            true,
            [1, 1],
            [true, true],
        ],
    );
    $switches = $elements($productsTab['html'], 'data-ew-switch');
    check(
        '[EB3] ★ the bar\'s panels: Link asks the words (required) and a title, New tab a switcher left on No; Card ticks Picture, Name, SKU, Price, Button and Links to the product, all ticked, so it starts as the shop\'s card; no combination on a product without one',
        [
            array_column($elements($productsTab['html'], 'data-ew-panel'), 'data-ew-panel'),
            array_column($elements($productsTab['html'], 'data-ew-link'), 'data-ew-link'),
            isset($elements($productsTab['html'], 'data-ew-link')[0]['required']),
            array_map(static fn (array $radio): array => [$radio['data-ew-switch'], $radio['value'] ?? '', isset($radio['checked'])], $switches),
            array_map(static fn (array $box): array => [$box['data-ew-part'], $box['type'] ?? '', isset($box['checked'])], $elements($productsTab['html'], 'data-ew-part')),
            isset($elements($productsTab['html'], 'data-ew-part-link')[0]['checked']),
            \count($elements($productsTab['html'], 'data-ew-combination')),
        ],
        [
            ['link', 'card'],
            ['words', 'title'],
            true,
            [['blank', '0', true], ['blank', '1', false]],
            array_map(static fn (string $part): array => [$part, 'checkbox', true], ['image', 'name', 'sku', 'price', 'button']),
            true,
            0,
        ],
    );
    $withVariants = $modal('Items', ['context' => 'com_content.article', 'editor' => $editor, 'filter' => ['search' => 'id:' . $variants]]);
    $variantRow = $elements($withVariants['html'], 'data-ew-product')[0] ?? [];
    $combinations = $elements($withVariants['html'], 'data-ew-combination');
    check(
        '[EB3] ★ a product\'s published combinations, each with Link and Card of its own and its values by field (the choice its page opens on, sel[]); an unpublished one is not offered',
        [
            array_map(static fn (array $row): array => [(int) $row['data-ew-variant'], (array) json_decode($row['data-ew-selection'] ?? '{}', true)], $combinations),
            array_column($elements($withVariants['html'], 'data-ew-action'), 'data-ew-action'),
            str_contains($withVariants['html'], 'data-ew-variants='),
        ],
        [[[$grey, [$toneId => (int) $tone['values']['Grey']]]], ['link', 'card', 'link', 'card'], false],
    );
    check(
        '[EB3] its search keeps the window: the form posts to the Products tab for the same screen and editor',
        $step($queryOf((string) (preg_match('/<form action="([^"]*)"/', $productsTab['html'], $form) === 1 ? $form[1] : ''))),
        ['items', 'modal', 0, 0, 'com_content.article', $editor],
    );
    $record = $modal('Items', ['filter' => ['search' => 'id:' . $own]]);
    check(
        '[EB3] the same list opened by a form\'s product field still picks the product by its number, with no window',
        [$record['error'], array_map(static fn (array $pick): int => (int) $pick['data-id'], $elements($record['html'], 'data-content-select')), $tabsOf($record['html']), $productLine($record['html'])],
        [null, [$own], [], null],
    );

    // [EB4] The Fields tab, a product's own texts.
    $ownFields = $modal('Itemfields', ['context' => 'com_alfa.item', 'item' => $own, 'editor' => $editor] + $mine);
    check('[EB4] fixture: the Fields tab draws in this process', $ownFields['error'], null);
    $line = $productLine($ownFields['html']);
    check(
        '[EB4] ★ the line: "Product: this product" with its name, and no other product to choose',
        [$says($line, Text::sprintf('COM_ALFA_EDITOR_WINDOW_PRODUCT_OWN', $ownName)), $line['links'] ?? null],
        [true, []],
    );
    check(
        '[EB4] ★ each field puts {afield 3} with no item=: Name and values, Values only, Name only; a column of this product\'s values in its order, or that it prints nothing',
        $fieldRows($ownFields['html']),
        [
            $colourId => [$fieldOutputs($colourId), 'Blue & Grey, Red'],
            $sizeId => [$fieldOutputs($sizeId), Text::_('COM_ALFA_EDITOR_WINDOW_NO_VALUE')],
            $finishId => [$fieldOutputs($finishId), Text::_('COM_ALFA_EDITOR_WINDOW_NO_VALUE')],
            $toneId => [$fieldOutputs($toneId), Text::_('COM_ALFA_EDITOR_WINDOW_NO_VALUE')],
        ],
    );
    $newProduct = $modal('Itemfields', ['context' => 'com_alfa.item', 'item' => 0, 'editor' => $editor] + $mine);
    check(
        '[EB4] a product not saved yet: the line says so, the same variables, and no column',
        [$says($productLine($newProduct['html']), Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_OWN_NEW')), array_map(static fn (array $row): array => [$row[0], $row[1]], $fieldRows($newProduct['html']))],
        [true, array_map(static fn (array $row): array => [$row[0], null], $fieldRows($ownFields['html']))],
    );

    // [EB5] The Fields tab, a page section's body.
    $section = $modal('Itemfields', ['context' => 'com_alfa.pagesection', 'item' => 0, 'editor' => $editor] + $mine);
    $line = $productLine($section['html']);
    check(
        '[EB5] ★ the line: "the product of each page this section is shown on", with Choose one product instead',
        [$says($line, Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_SECTION')), $says($line, Text::_('COM_ALFA_EDITOR_WINDOW_CHOOSE_ONE_INSTEAD')), array_map($step, $line['links'] ?? [])],
        [true, true, [['items', 'modal', 0, 1, 'com_alfa.pagesection', $editor]]],
    );
    check(
        '[EB5] ★ each field puts {afield 3} with no item=, its column says each page\'s own product',
        $fieldRows($section['html'])[$colourId] ?? null,
        [$fieldOutputs($colourId), Text::_('COM_ALFA_EDITOR_WINDOW_EACH_PAGE')],
    );
    $sectionChooser = $modal('Items', ['fields' => 1, 'context' => 'com_alfa.pagesection', 'editor' => $editor, 'filter' => ['search' => 'id:' . $other]]);
    check(
        '[EB5] the products to choose from say whose values follow, offer Back to each page\'s product, and a product\'s Choose opens its fields',
        [
            $says($productLine($sectionChooser['html']), Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_CHOOSE_SECTION')),
            array_map($step, $productLine($sectionChooser['html'])['links'] ?? []),
            array_values(array_unique(array_map(static fn (array $link): int => (int) $link['item'], array_filter(array_map($queryOf, array_column($elements($sectionChooser['html'], 'href'), 'href')), static fn (array $query): bool => ($query['view'] ?? '') === 'itemfields' && (int) ($query['item'] ?? 0) > 0)))),
        ],
        [true, [['itemfields', 'modal', 0, 0, 'com_alfa.pagesection', $editor]], [$other]],
    );
    $sectionChosen = $modal('Itemfields', ['context' => 'com_alfa.pagesection', 'item' => $other, 'editor' => $editor] + $mine);
    $line = $productLine($sectionChosen['html']);
    check(
        '[EB5] ★ after a choice: "Product: <name>", item=, its values, Change product and Back to each page\'s product',
        [
            $says($line, Text::sprintf('COM_ALFA_EDITOR_WINDOW_PRODUCT_CHOSEN', $otherName, (string) ($sectionChosen['view']->modalExample ?? ''))),
            array_map($step, $line['links'] ?? []),
            $fieldRows($sectionChosen['html'])[$colourId] ?? null,
        ],
        [
            true,
            [['items', 'modal', 0, 1, 'com_alfa.pagesection', $editor], ['itemfields', 'modal', 0, 0, 'com_alfa.pagesection', $editor]],
            [$fieldOutputs($colourId, $other), 'Red'],
        ],
    );

    // [EB6] The Fields tab in an article, a category's or a manufacturer's text.
    foreach (['com_content.article', 'com_alfa.category', 'com_alfa.manufacturer'] as $context) {
        $none = $modal('Itemfields', ['context' => $context, 'item' => 0, 'editor' => $editor] + $mine);
        $line = $productLine($none['html']);
        check(
            '[EB6] ★ ' . $context . ': "Product: none yet. Here a field needs a product.", Choose a product, and no field to put',
            [$says($line, Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_NONE')), array_map($step, $line['links'] ?? []), $fieldRows($none['html'])],
            [true, [['items', 'modal', 0, 1, $context, $editor]], []],
        );
    }

    $chooser = $modal('Items', ['fields' => 1, 'context' => 'com_content.article', 'editor' => $editor, 'filter' => ['search' => 'id:' . $other]]);
    check(
        '[EB6] ★ the product list (the Products tab\'s search and pages) under the same line; Choose opens the product\'s fields; its search keeps the step',
        [
            $says($productLine($chooser['html']), Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_NONE')),
            $tabsOf($chooser['html'])['fields'][0] ?? null,
            array_values(array_unique(array_map($step, array_filter(array_map($queryOf, array_column($elements($chooser['html'], 'href'), 'href')), static fn (array $query): bool => ($query['view'] ?? '') === 'itemfields')), SORT_REGULAR)),
            $step($queryOf((string) (preg_match('/<form action="([^"]*)"/', $chooser['html'], $form) === 1 ? $form[1] : ''))),
            $elements($chooser['html'], 'data-ew-product'),
        ],
        [true, true, [['itemfields', 'modal', $other, 0, 'com_content.article', $editor]], ['items', 'modal', 0, 1, 'com_content.article', $editor], []],
    );
    $chosen = $modal('Itemfields', ['context' => 'com_content.article', 'item' => $other, 'editor' => $editor] + $mine);
    $line = $productLine($chosen['html']);
    $example = (string) ($chosen['view']->modalExample ?? '');
    check(
        '[EB6] ★ the line\'s example is a variable of the product chosen, one of its own fields with its real number, not a fixed {afield 3 item=12}',
        [\in_array($example, ['{afield ' . $colourId . ' item=' . $other . '}', '{afield ' . $sizeId . ' item=' . $other . '}'], true), $says($line, $example)],
        [true, true],
    );
    check(
        '[EB6] ★ the line is no alert: Atum colours a link in an alert as its text, so Change product would read dark on blue',
        preg_match('/<(div|p)\b[^>]*\bclass="[^"]*\balert\b[^"]*"[^>]*\sdata-ew-product-line/', $chosen['html'] . $sectionChosen['html'] . $none['html'] . $chooser['html']),
        0,
    );
    $draftChosen = $modal('Itemfields', ['context' => 'com_content.article', 'item' => $draft, 'editor' => $editor] + $mine);
    check(
        '[EB6] ★ a draft chosen: the line says its fields print nothing until it is published, and the column shows no value',
        [$says($productLine($draftChosen['html']), Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_NOT_OUT')), $fieldRows($draftChosen['html'])[$colourId][1] ?? null, $says($line, Text::_('COM_ALFA_EDITOR_WINDOW_PRODUCT_NOT_OUT'))],
        [true, Text::_('COM_ALFA_EDITOR_WINDOW_NO_VALUE'), false],
    );
    check(
        '[EB6] ★ after a choice: "Product: <name>", Change product, item= with its values, or that it prints nothing',
        [
            $says($line, Text::sprintf('COM_ALFA_EDITOR_WINDOW_PRODUCT_CHOSEN', $otherName, $example)),
            array_map($step, $line['links'] ?? []),
            $fieldRows($chosen['html']),
        ],
        [
            true,
            [['items', 'modal', 0, 1, 'com_content.article', $editor]],
            [
                $colourId => [$fieldOutputs($colourId, $other), 'Red'],
                $sizeId => [$fieldOutputs($sizeId, $other), 'XL'],
                $finishId => [$fieldOutputs($finishId, $other), Text::_('COM_ALFA_EDITOR_WINDOW_NO_VALUE')],
                $toneId => [$fieldOutputs($toneId, $other), Text::_('COM_ALFA_EDITOR_WINDOW_NO_VALUE')],
            ],
        ],
    );
    check(
        '[EB6] the Fields tab\'s search, ordering and pages keep the screen, the product and the editor',
        $step($queryOf((string) (preg_match('/<form action="([^"]*)"/', $chosen['html'], $form) === 1 ? $form[1] : ''))),
        ['itemfields', 'modal', $other, 0, 'com_content.article', $editor],
    );

    // [EB7] The Categories tab.
    $categoriesTab = $modal('Categories', ['context' => 'com_content.article', 'editor' => $editor, 'filter' => ['search' => 'id:' . $category]]);
    check('[EB7] fixture: the Categories tab draws in this process', $categoriesTab['error'], null);
    $ticks = $elements($categoriesTab['html'], 'data-ew-category');
    check(
        '[EB7] ★ All products first, then the categories, each ticked by its number with its Filters page',
        array_map(static fn (array $tick) => [$tick['value'], $tick['data-ew-name'], $step($queryOf($tick['data-ew-filters-address'])), $queryOf($tick['data-ew-filters-address'])['filters'] ?? ''], $ticks),
        [
            ['all', Text::_('COM_ALFA_EDITOR_WINDOW_ALL_PRODUCTS'), ['categories', 'modal', 0, 0, 'com_content.article', $editor], 'all'],
            [(string) $category, (string) MultilingualHelper::getTranslatedValue(id: $category, tableName: '#__alfa_categories', primaryColumnName: 'id_category', field: 'name'), ['categories', 'modal', 0, 0, 'com_content.article', $editor], (string) $category],
        ],
    );
    $sorts = $elements($categoriesTab['html'], 'data-ew-ordering');
    check(
        '[EB7] ★ Show a segmented row: Card, Subcategories, Products, Path, Link, Card chosen; Picture and Product count; How many up to the cards\' most, its default the placeholder; the sorts by their words',
        [
            array_map(static fn (array $radio): array => [$radio['value'], $radio['type'] ?? '', $radio['class'] ?? '', isset($radio['checked'])], $elements($categoriesTab['html'], 'data-ew-show')),
            array_map(static fn (array $box): array => [$box['data-ew-option'], $box['type'] ?? '', isset($box['checked'])], $elements($categoriesTab['html'], 'data-ew-option')),
            [(int) ($elements($categoriesTab['html'], 'data-ew-number')[0]['max'] ?? 0), (int) ($elements($categoriesTab['html'], 'data-ew-number')[0]['placeholder'] ?? 0)],
            array_combine(array_column($sorts, 'value'), array_column($sorts, 'data-ew-ordering')),
        ],
        [
            array_map(static fn (string $show): array => [$show, 'radio', 'btn-check', $show === 'card'], ['card', 'children', 'products', 'path', 'link']),
            [['image', 'checkbox', false], ['count', 'checkbox', false]],
            [ProductCards::CATEGORY_COUNT_MAX, ProductCards::CATEGORY_COUNT],
            ['' => ''] + array_map(static fn (array $sort): string => $sort['ordering'], FilterChoices::sorts()),
        ],
    );
    check(
        '[EB7] ★ each option shown for the shows that take it; Link after them a switcher on Yes, New tab on No; the settings, the line and Insert in one bar; the chips\' place and the line under them that says which ticks a show of one category unticked; every option\'s "?" a details element, right after its label (How many ?)',
        [
            array_column($elements($categoriesTab['html'], 'data-ew-for-show'), 'data-ew-for-show'),
            array_map(static fn (array $radio): array => [$radio['data-ew-switch'], $radio['value'] ?? '', isset($radio['checked'])], $elements($categoriesTab['html'], 'data-ew-switch')),
            array_column($elements($categoriesTab['html'], 'data-ew-panel'), 'data-ew-panel'),
            [\count($elements($categoriesTab['html'], 'data-ew-bar')), \count($elements($categoriesTab['html'], 'data-ew-ticked')), \count($elements($categoriesTab['html'], 'data-ew-insert')), \count($elements($categoriesTab['html'], 'data-ew-dropped'))],
            \count($elements($categoriesTab['html'], 'data-ew-help')) === preg_match_all('/<details\b[^>]*\sdata-ew-help\b/', $categoriesTab['html']),
            \count($elements($categoriesTab['html'], 'data-ew-help')) >= 7,
            preg_match('/<label\b[^>]*\sfor="ew-number"[^>]*>[^<]*<\/label>\s*<details\b[^>]*\sdata-ew-help\b/', $categoriesTab['html']),
        ],
        [
            ['card children', 'products', 'products', 'products', 'products link'],
            [['link', '0', false], ['link', '1', true], ['blank', '0', true], ['blank', '1', false]],
            ['choices', 'link'],
            [1, 1, 1, 1],
            true,
            true,
            1,
        ],
    );
    check(
        '[EB7] the sorts are words {acategory} takes, with the order the category\'s page reads',
        array_diff_assoc(array_map(static fn (array $sort): string => $sort['ordering'], FilterChoices::sorts()), TextTokens::ORDERS),
        [],
    );

    // All products is a link only where the shop has a page of all its products: a published menu item of the general
    // listing. Read here on the second connection.
    $generalListing = false;

    foreach ($oracle->setQuery(
        "SELECT link FROM `{$p}menu` WHERE client_id = 0 AND published = 1 AND type = 'component' AND link LIKE 'index.php?option=com_alfa&view=items%'",
    )->loadColumn() as $link) {
        parse_str((string) parse_url((string) $link, PHP_URL_QUERY), $menuQuery);
        $generalListing = $generalListing || (int) ($menuQuery['category_id'] ?? 0) <= 0;
    }

    $root = $elements($categoriesTab['html'], 'data-ew-editor')[0] ?? [];
    check(
        '[EB7] ★ All products may be a link only where the shop has a page of all its products (' . ($generalListing ? 'this site has one' : 'this site has none') . ')',
        [$root['data-ew-all-link'] ?? null, $root['data-ew-editor'] ?? null, isset($root['data-ew-filters-for'])],
        [$generalListing ? '1' : '0', $editor, false],
    );

    // [EB8] The Filters page.
    $filtersPage = $modal('Categories', ['context' => 'com_content.article', 'editor' => $editor, 'filters' => (string) $category]);
    check('[EB8] fixture: the Filters page draws in this process', $filtersPage['error'], null);
    $filterBoxes = static function (string $html) use ($elements): array {
        $out = [];

        foreach ($elements($html, 'data-ew-filter') as $input) {
            $out[$input['data-ew-filter']][] = [$input['data-ew-param'], $input['value'] ?? ''];
        }

        return $out;
    };
    $boxes = $filterBoxes($filtersPage['html']);
    $root = $elements($filtersPage['html'], 'data-ew-editor')[0] ?? [];
    $sorted = static function (array $pairs): array {
        sort($pairs);

        return $pairs;
    };
    check(
        '[EB8] ★ a category\'s Filters page names it and offers Its products and Link, the sort for both',
        [
            $root['data-ew-filters-for'] ?? null,
            $root['data-ew-filters-name'] ?? null,
            array_column($elements($filtersPage['html'], 'data-ew-show'), 'value'),
            $elements($filtersPage['html'], 'data-ew-order')[0]['id'] ?? null,
            str_contains($filtersPage['html'], 'data-ew-for-show="products link"'),
            $elements($filtersPage['html'], 'data-ew-category'),
        ],
        [(string) $category, (string) MultilingualHelper::getTranslatedValue(id: $category, tableName: '#__alfa_categories', primaryColumnName: 'id_category', field: 'name'), ['products', 'link'], 'ew-order', true, []],
    );
    check(
        '[EB8] ★ the manufacturers of its products, with the keys the category\'s page reads: filter[manufacturer][]',
        $sorted($boxes['manufacturer'] ?? []),
        $sorted([['filter[manufacturer][]', (string) $makers['one']], ['filter[manufacturer][]', (string) $makers['two']]]),
    );
    check(
        '[EB8] ★ only the fields its filters offer, with their values: filter[fields][5][]; a field the filters leave out, or another category\'s, is not offered',
        [
            $sorted($boxes['field' . $colourId] ?? []),
            isset($boxes['field' . $sizeId]),
            isset($boxes['field' . $finishId]),
        ],
        [
            $sorted([['filter[fields][' . $colourId . '][]', (string) $colour['values']['Red']], ['filter[fields][' . $colourId . '][]', (string) $colour['values']['Blue & Grey']]]),
            false,
            false,
        ],
    );
    $sells = ShopMode::sellsOnline();
    check(
        '[EB8] ★ new and featured; the prices and on sale only where the shop shows prices (' . ($sells ? 'this one does' : 'this one does not') . ')',
        [
            $boxes['new'] ?? null, $boxes['featured'] ?? null,
            $boxes['price_min'] ?? null, $boxes['price_max'] ?? null, $boxes['on_sale'] ?? null,
        ],
        [
            [['filter[new]', '1']], [['filter[featured]', '1']],
            $sells ? [['filter[price_min]', '']] : null, $sells ? [['filter[price_max]', '']] : null, $sells ? [['filter[on_sale]', '1']] : null,
        ],
    );
    $allPage = $modal('Categories', ['context' => 'com_content.article', 'editor' => $editor, 'filters' => 'all']);
    $allBoxes = $filterBoxes($allPage['html']);
    $root = $elements($allPage['html'], 'data-ew-editor')[0] ?? [];
    check(
        '[EB8] ★ All products\' Filters page offers every field the filters can use, this category\'s and the other\'s, and the shop\'s manufacturers',
        [
            $root['data-ew-filters-for'] ?? null,
            isset($allBoxes['field' . $colourId]), isset($allBoxes['field' . $finishId]), isset($allBoxes['field' . $sizeId]),
            array_values(array_intersect([(string) $makers['one'], (string) $makers['two']], array_column($allBoxes['manufacturer'] ?? [], 1))),
        ],
        ['all', true, true, false, [(string) $makers['one'], (string) $makers['two']]],
    );

    // [EB9] A filtered address loads filtered on the server: the storefront's products list, as the category's page
    // builds it from a fresh request, before any script. The address is the one the window writes (the window's
    // categoryAddress(), proven by tests/content/editor-window-output.test.mjs), read as PHP reads a query string.
    $siteApp = $container->get(\Joomla\CMS\Application\SiteApplication::class);
    $listed = static function (string $address) use ($siteApp, $runProducts): array {
        parse_str((string) parse_url($address, PHP_URL_QUERY), $request);
        $input = $siteApp->getInput();

        foreach (['option', 'view', 'layout', 'category_id', 'filter', 'list', 'limitstart', 'Itemid', 'id'] as $name) {
            $input->set($name, null);
        }

        foreach ($request as $name => $value) {
            $input->set($name, $value);
        }

        $model = $siteApp->bootComponent('com_alfa')->getMVCFactory()->createModel('Items', 'Site', []);
        // The first read of the state populates it from the request.
        $state = [
            (int) $model->getState('filter.category_id'),
            array_map('intval', (array) $model->getState('filter.manufacturer', [])),
            array_map(static fn ($values): array => array_map('intval', (array) $values), (array) $model->getState('filter.fields', [])),
            (int) $model->getState('filter.featured'),
        ];
        // The run's products only, whatever the shop holds besides.
        $model->setState('filter.id', $runProducts);
        $model->setState('plugin.layouts', false);
        $model->setState('list.media', false);
        $model->setState('list.price', false);
        $model->setState('list.limit', 0);
        $model->setState('list.start', 0);
        $ids = array_map(static fn (object $item): int => (int) $item->id, $model->getItems() ?: []);
        sort($ids);

        return [$state, $ids];
    };
    $red = (int) $colour['values']['Red'];
    $base = 'index.php?option=com_alfa&view=items&category_id=' . $category;
    $makerOne = $makers['one'];
    $makerTwo = $makers['two'];
    $filtered = $base . '&filter[manufacturer][]=' . $makerOne . '&filter[fields][' . $colourId . '][]=' . $red;
    $serverSide = ['error' => null];

    try {
        Factory::$application = $siteApp;
        $siteApp->loadLanguage($app->getLanguage());
        $siteApp->loadIdentity($superUser);
        $siteApp->loadDocument();
        $everyOne = [$own, $other, $variants];
        sort($everyOne);
        $serverSide['plain'] = $listed($base);
        $serverSide['filtered'] = $listed($filtered);
        $serverSide['featured'] = $listed($base . '&filter[manufacturer][]=' . $makerOne . '&filter[manufacturer][]=' . $makerTwo . '&filter[featured]=1');
        $serverSide['all'] = $listed('index.php?option=com_alfa&view=items&filter[manufacturer][]=' . $makerTwo);
    } catch (\Throwable $e) {
        $serverSide['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        Factory::$application = $app;
    }

    $apartAndOther = [$other, $apart];
    sort($apartAndOther);
    check('[EB9] fixture: the storefront\'s list reads in this process', $serverSide['error'], null);
    check(
        '[EB9] ★ the category\'s address unfiltered lists its products',
        $serverSide['plain'] ?? null,
        [[$category, [], [], 0], $everyOne ?? []],
    );
    check(
        '[EB9] ★ filter[manufacturer][]=' . $makerOne . '&filter[fields][' . $colourId . '][]=' . $red . ' is read from the address on the server and lists the one product that matches',
        $serverSide['filtered'] ?? null,
        [[$category, [$makerOne], [$colourId => [$red]], 0], [$own]],
    );
    check(
        '[EB9] ★ two manufacturers count as either, featured narrows to the featured one',
        $serverSide['featured'] ?? null,
        [[$category, [$makerOne, $makerTwo], [], 1], [$own]],
    );
    check(
        '[EB9] the address of all the products, filtered, lists the shop\'s products of every category that match',
        $serverSide['all'] ?? null,
        [[0, [$makerTwo], [], 0], $apartAndOther],
    );

    // [EB10] A stored link is shown as the page's address: Joomla's System SEF plugin rewrites the plain address the
    // window put, escaped as the window escapes it, as it does a link of Joomla's Article button, on the site.
    $ownHref = (string) (($rows[0] ?? [])['data-ew-href'] ?? '');

    // A combination's Link: its product's address with the combination's value of each field, as the window's script
    // writes it (variantAddress(), proved in editor-window-output.test.mjs [EW10]).
    $comboSelection = (array) json_decode((string) (($combinations[0] ?? [])['data-ew-selection'] ?? '{}'), true);
    ksort($comboSelection);
    $comboHref = (string) ($variantRow['data-ew-href'] ?? '') . implode('', array_map(
        static fn (int $fieldId, int $valueId): string => '&sel[' . $fieldId . ']=' . $valueId,
        array_keys($comboSelection),
        array_values($comboSelection),
    ));
    $stored = [
        'product' => $ownHref,
        'combination' => $comboHref,
        'category' => $base,
        'filtered' => $filtered,
        'manufacturer' => 'index.php?option=com_alfa&view=manufacturer&id=' . $makerOne,
    ];

    if ($generalListing) {
        $stored['all'] = 'index.php?option=com_alfa&view=items';
    }

    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $anchor = static fn (string $href): string => '<a href="' . $escape($href) . '" title="' . $escape('Front & "rear"') . '" target="_blank" rel="noopener">' . $escape('Pads <for> you') . '</a>';
    $sef = ['error' => null];

    try {
        Factory::$application = $siteApp;
        $siteApp->setBody('<body><p>' . implode('</p><p>', array_map($anchor, $stored)) . '</p></body>');
        $plugin = $siteApp->bootPlugin('sef', 'system');
        (new ReflectionProperty($plugin, 'isRewritten'))->setValue($plugin, false);
        (new ReflectionMethod($plugin, 'rewriteUrls'))->invoke($plugin, $siteApp);
        preg_match_all('/<a href="([^"]*)"([^>]*)>([^<]*)<\/a>/', (string) $siteApp->getBody(), $shown, PREG_SET_ORDER);
        $sef['on'] = (bool) $siteApp->get('sef');
        $sef['enabled'] = PluginHelper::isEnabled('system', 'sef');
        $sef['shown'] = [];
        $sef['built'] = [];
        $sef['parsed'] = [];
        $keptScript = $_SERVER['SCRIPT_FILENAME'] ?? null;
        $_SERVER['SCRIPT_FILENAME'] = (\defined('JPATH_PUBLIC') ? JPATH_PUBLIC : JPATH_ROOT) . '/index.php';

        try {
            foreach (array_keys($stored) as $i => $kind) {
                $sef['shown'][$kind] = [$shown[$i][1] ?? null, $shown[$i][2] ?? null, $shown[$i][3] ?? null];
                $sef['built'][$kind] = Route::_($stored[$kind]);

                // The address as the site's router reads a visitor's request for it. This process builds the site's
                // addresses under Uri::root(true), the folder above the administrator's (/administrator here), while
                // the router's first parse rule (SiteRouter::parseInit()) takes Uri::base(true) off the front, which in
                // a command line process is the request's own path (/administrator/index.php): read as built, every
                // address lost its first letters to that cut and was not found. On the site both are the site's
                // folder. So the address's root is swapped for the base the router takes off, and the router reads
                // the rest exactly as on the site. It is asked over https, as a site that forces HTTPS for the entire
                // site is asked: an http address there is answered with a redirect to https, which ends this process
                // (SiteRouter::parseCheckSSL()).
                $path = html_entity_decode((string) ($shown[$i][1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $root = Uri::root(true);
                $asked = Uri::base(true) . ($root !== '' && str_starts_with($path, $root . '/') ? substr($path, \strlen($root)) : $path);
                $uri = null;

                try {
                    $uri = new Uri('https://localhost' . $asked);
                    $vars = $siteApp->getRouter()->parse($uri, false);
                    $sef['parsed'][$kind] = [$vars['option'] ?? '', $vars['view'] ?? '', (int) ($vars['id'] ?? 0), (int) ($vars['category_id'] ?? 0), $vars['filter'] ?? [], $vars['sel'] ?? []];
                } catch (\Throwable $e) {
                    $sef['parsed'][$kind] = \get_class($e) . ': ' . $e->getMessage() . ' (asked ' . $asked . ', the router left ' . ($uri ?? null)?->getPath() . ')';
                }
            }
        } finally {
            $_SERVER['SCRIPT_FILENAME'] = $keptScript;
        }
    } catch (\Throwable $e) {
        $sef['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        Factory::$application = $app;
    }

    check('[EB10] fixture: the SEF plugin rewrites a page in this process', $sef['error'], null);

    if (empty($sef['enabled']) || empty($sef['on'])) {
        echo '  note [EB10] this site ' . (empty($sef['enabled']) ? 'has the System SEF plugin off' : 'keeps search engine friendly addresses off')
            . ": its pages show the plain address, as Joomla's own links\n";
    }

    check(
        '[EB10] ★ each stored link is shown with the address Joomla\'s router builds for it on the site, its title, new tab and words kept',
        $sef['shown'] ?? null,
        array_map(
            static fn (string $built): array => [$built, ' title="' . $escape('Front & "rear"') . '" target="_blank" rel="noopener"', $escape('Pads <for> you')],
            $sef['built'] ?? [],
        ),
    );

    if (!empty($sef['on'])) {
        check(
            '[EB10] ★ with search engine friendly addresses on, none of them is the plain address any more',
            array_filter(array_map(static fn (array $shown): bool => str_contains((string) $shown[0], 'option=com_alfa'), $sef['shown'] ?? [])),
            [],
        );
        $wanted = [
            'product' => ['com_alfa', 'item', $own, $category, [], []],
            'combination' => ['com_alfa', 'item', $variants, $category, [], [$toneId => (string) $tone['values']['Grey']]],
            'category' => ['com_alfa', 'items', 0, $category, [], []],
            'filtered' => ['com_alfa', 'items', 0, $category, ['manufacturer' => [(string) $makerOne], 'fields' => [$colourId => [(string) $red]]], []],
            'manufacturer' => ['com_alfa', 'manufacturer', $makerOne, 0, [], []],
        ];

        if ($generalListing) {
            $wanted['all'] = ['com_alfa', 'items', 0, 0, [], []];
        }

        check(
            '[EB10] ★ and each address leads back to the product, a combination\'s product with its choice, the category, the manufacturer, the filters kept, as the site\'s router reads it',
            $sef['parsed'] ?? null,
            $wanted,
        );
        $comboParsed = $sef['parsed']['combination'] ?? [];
        check(
            '[EB10] ★ the combination\'s choice read back is the one its product page opens on (VariantHelper::selectionOf, as requestSelection reads sel[])',
            \is_array($comboParsed) ? VariantHelper::selectionOf(selected: (array) ($comboParsed[5] ?? []), options: [], payloads: [])['selection'] : $comboParsed,
            [$toneId => (int) $tone['values']['Grey']],
        );
    }

    // [EB11] The Manufacturers tab.
    $manufacturersTab = $modal('Manufacturers', ['context' => 'com_content.article', 'editor' => $editor, 'filter' => ['search' => $run]]);
    check('[EB11] fixture: the Manufacturers tab draws in this process', $manufacturersTab['error'], null);
    $makerTicks = array_map(
        static fn (array $tick): array => [(int) $tick['value'], $tick['data-ew-name'], $step($queryOf($tick['data-ew-filters-address'])), (int) ($queryOf($tick['data-ew-filters-address'])['filters'] ?? 0)],
        $elements($manufacturersTab['html'], 'data-ew-manufacturer'),
    );
    usort($makerTicks, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
    $makersPage = ['manufacturers', 'modal', 0, 0, 'com_content.article', $editor];
    check(
        '[EB11] ★ the manufacturers the search finds, each ticked by its number with its name and its Filters page',
        $makerTicks,
        [
            [$makers['one'], 'EB maker one ' . $run, $makersPage, $makers['one']],
            [$makers['two'], 'EB maker two ' . $run, $makersPage, $makers['two']],
        ],
    );
    preg_match('/<select\b[^>]*\sdata-ew-order[^>]*>(.*?)<\/select>/s', $manufacturersTab['html'], $makerSelect);
    preg_match_all('/<option value="([^"]*)"/', $makerSelect[1] ?? '', $makerSorts);
    $makerOptions = $elements($manufacturersTab['html'], 'data-ew-option');
    check(
        '[EB11] ★ Show: Card, Products, Link; Logo and Name ticked; Link after them a switcher on Yes; How many up to the cards\' most; the sorts by their words',
        [
            array_column($elements($manufacturersTab['html'], 'data-ew-show'), 'value'),
            array_map(static fn (array $box): array => [$box['data-ew-option'], isset($box['checked'])], $makerOptions),
            array_map(static fn (array $radio): array => [$radio['data-ew-switch'], $radio['value'] ?? '', isset($radio['checked'])], $elements($manufacturersTab['html'], 'data-ew-switch')),
            (int) ($elements($manufacturersTab['html'], 'data-ew-number')[0]['max'] ?? 0),
            $makerSorts[1],
        ],
        [
            ['card', 'products', 'link'],
            [['logo', true], ['name', true]],
            [['link', '0', false], ['link', '1', true], ['blank', '0', true], ['blank', '1', false]],
            ProductCards::CATEGORY_COUNT_MAX,
            ['', ...array_keys(FilterChoices::sorts())],
        ],
    );
    $makerRoot = $elements($manufacturersTab['html'], 'data-ew-editor')[0] ?? [];
    check(
        '[EB11] ★ Filters only for Its products (the manufacturer\'s page reads no filter, so a link takes none); the tabs, Manufacturers the page\'s; the Link panel and Insert',
        [
            array_column($elements($manufacturersTab['html'], 'data-ew-for-show'), 'data-ew-for-show'),
            \count($elements($manufacturersTab['html'], 'data-ew-filters-go')),
            str_contains($manufacturersTab['html'], 'data-ew-for-show="products link"'),
            array_map(static fn (array $tab): bool => $tab[0], $tabsOf($manufacturersTab['html'])),
            [$makerRoot['data-ew-editor'] ?? null, isset($makerRoot['data-ew-manufacturer-filters-for'])],
            [\count($elements($manufacturersTab['html'], 'data-ew-link')), \count($elements($manufacturersTab['html'], 'data-ew-insert')), \count($elements($manufacturersTab['html'], 'data-ew-bar'))],
        ],
        [
            ['card', 'products', 'products', 'products', 'products'],
            1,
            false,
            ['products' => false, 'categories' => false, 'manufacturers' => true, 'fields' => false],
            [$editor, false],
            [2, 1, 1],
        ],
    );
    check(
        '[EB11] its search keeps the window: the form posts to the Manufacturers tab for the same screen and editor',
        $step($queryOf((string) (preg_match('/<form action="([^"]*)"/', $manufacturersTab['html'], $makerForm) === 1 ? $makerForm[1] : ''))),
        $makersPage,
    );

    // A manufacturer's Filters page: the choices of the list of its products.
    $makerFilters = static function (int $makerId) use ($modal, $editor, $elements, $filterBoxes): array {
        $page = $modal('Manufacturers', ['context' => 'com_content.article', 'editor' => $editor, 'filters' => (string) $makerId]);
        $root = $elements($page['html'], 'data-ew-editor')[0] ?? [];

        return [
            'error' => $page['error'],
            'for' => [$root['data-ew-manufacturer-filters-for'] ?? null, $root['data-ew-manufacturer-filters-name'] ?? null],
            'shows' => array_column($elements($page['html'], 'data-ew-show'), 'value'),
            'ticks' => \count($elements($page['html'], 'data-ew-manufacturer')),
            'boxes' => $filterBoxes($page['html']),
        ];
    };
    $oneFilters = $makerFilters($makers['one']);
    $twoFilters = $makerFilters($makers['two']);
    check('[EB11] fixture: a manufacturer\'s Filters page draws in this process', [$oneFilters['error'], $twoFilters['error']], [null, null]);
    check(
        '[EB11] ★ a manufacturer\'s Filters page names it and offers Its products alone, no list and no manufacturers to choose',
        [$oneFilters['for'], $oneFilters['shows'], $oneFilters['ticks'], isset($oneFilters['boxes']['manufacturer'])],
        [[(string) $makers['one'], 'EB maker one ' . $run], ['products'], 0, false],
    );
    check(
        '[EB11] ★ the fields the manufacturer\'s products carry, with their values: maker one Colour\'s two, not Finish; maker two Colour\'s Red and Finish\'s Matte',
        [
            $sorted($oneFilters['boxes']['field' . $colourId] ?? []),
            isset($oneFilters['boxes']['field' . $finishId]),
            $twoFilters['boxes']['field' . $colourId] ?? null,
            $twoFilters['boxes']['field' . $finishId] ?? null,
            isset($oneFilters['boxes']['field' . $sizeId]) || isset($twoFilters['boxes']['field' . $sizeId]),
        ],
        [
            $sorted([['filter[fields][' . $colourId . '][]', (string) $colour['values']['Red']], ['filter[fields][' . $colourId . '][]', (string) $colour['values']['Blue & Grey']]]),
            false,
            [['filter[fields][' . $colourId . '][]', (string) $colour['values']['Red']]],
            [['filter[fields][' . $finishId . '][]', (string) $finish['values']['Matte']]],
            false,
        ],
    );
    check(
        '[EB11] ★ new and featured; the prices and on sale only where the shop shows prices (' . ($sells ? 'this one does' : 'this one does not') . ')',
        [
            $oneFilters['boxes']['new'] ?? null, $oneFilters['boxes']['featured'] ?? null,
            $oneFilters['boxes']['price_min'] ?? null, $oneFilters['boxes']['price_max'] ?? null, $oneFilters['boxes']['on_sale'] ?? null,
        ],
        [
            [['filter[new]', '1']], [['filter[featured]', '1']],
            $sells ? [['filter[price_min]', '']] : null, $sells ? [['filter[price_max]', '']] : null, $sells ? [['filter[on_sale]', '1']] : null,
        ],
    );

    // The tab's permission: the Manufacturers list's.
    $withoutMakers = new class () extends User {
        public function authorise($action, $assetname = null)
        {
            return $action !== 'alfa.manufacturers.view';
        }
    };
    $articleWindow = new EditorWindow(screen: 'com_content.article', editor: $editor);
    check(
        '[EB11] ★ the tab asks the permission of the Manufacturers list: without it every other tab, not this one',
        [
            AlfaHelper::screenPermission(view: 'manufacturers', layout: 'modal'),
            array_keys($articleWindow->tabs(user: $withoutMakers)),
            array_keys($articleWindow->tabs(user: $superUser)),
            $step($queryOf($articleWindow->tabs(user: $superUser)[EditorWindow::TAB_MANUFACTURERS] ?? '')),
        ],
        [
            ['section' => 'manufacturers', 'action' => 'view'],
            ['products', 'categories', 'fields'],
            ['products', 'categories', 'manufacturers', 'fields'],
            $makersPage,
        ],
    );
} finally {
    Factory::$application = $app;
    $fx->rollback();
}

$after = $census();
$moved = [];

foreach ($before as $key => $rows) {
    if (($after[$key] ?? null) !== $rows && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$rows, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);

$finished = true;
echo "\neditor button: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
