<?php

/**
 * THE EDITOR BUTTONS: WHAT EACH MODAL PUTS IN A TEXT, FOR THE SCREEN THE EDITOR WRITES ON.
 *
 * Alfa Commerce's system plugin sets up two buttons on the administrator's editors (EditorButtons). The Alfa product
 * button puts {aitem ID}, {aitem ID variant=ID} or {acategory ID ...} where the editor's cursor is, from the products
 * modal and the categories modal. The Product field button puts a field by its number where the editor's cursor is:
 * {afield ID}, or with show=value or show=label. Which product the variable names follows the text: a product's own
 * texts name the page's product (no item=) and the modal shows that product's values beside each field; a page
 * section's body names the product of each page it is drawn on, or one product chosen; any other text (an article, a
 * category's or a manufacturer's description) names the product chosen in the products modal first, by its number
 * (item=ID), and the modal shows its values. Every arm runs the real path: the buttons as the editor asks them, and the
 * modals rendered by their views from a request.
 *
 *   [EB1] ★ the Product field button opens, on a product's screen, the fields of that product; on a page section's,
 *         the fields with no product; in an article and in a category's or a manufacturer's description, the
 *         products first; on a screen whose texts do not run the content plugins it is not offered.
 *   [EB2] ★ the products modal of that first step: a product's name leads to the fields of that product, carrying the
 *         screen and the editor, and sends nothing to the editor itself; its search keeps the step; the same modal
 *         opened by a form's product field still picks the product by its id.
 *   [EB3] ★ the fields modal on a product's screen: each field puts {afield ID} with no item=, its Value and Name
 *         buttons show=value and show=label, and a column shows this product's values of it, in the product's order, or
 *         No value.
 *   [EB4] ★ the fields modal for a product chosen: each field puts {afield ID item=ID}, the note names the product,
 *         the column shows its values, and another product can be chosen.
 *   [EB5] ★ the fields modal in a page section's body: {afield ID} with no item= and no column, and a product can be
 *         chosen; with one chosen there, item=ID, and the page's product can be named again.
 *   [EB6] the fields modal in a text of no product, with no product chosen: no field to put, the products offered.
 *   [EB7] the fields modal's search, ordering and pages keep the screen, the product and the editor.
 *   [EB8] ★ the Alfa product button is offered on every editor of the administrator, an article's, a product's and a
 *         screen's whose texts the Product field button leaves alone, and opens the products for that editor.
 *   [EB9] ★ its products modal: a product's name puts {aitem ID}, by the product's number, and each published variant
 *         under it {aitem ID variant=ID}; an unpublished variant is not offered; the categories are offered for the same
 *         editor; its search keeps the editor.
 *   [EB10] ★ its categories modal: a category's name puts {acategory ID}, by the category's number, and the choices
 *         above the list are written into it by the page's script (each name carries its base, the choices their
 *         options); the products are offered back for the same editor; its search keeps the editor.
 *   [EB11] a button the editor's field leaves out by its name (alfafield, alfaitem) is not offered.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: one published category, three products of this run's own (one with a published and an unpublished
 * variant), and two informational choice fields scoped to the category, one with values on the first product and one
 * with none, and a third the variants are made of, a field the customer chooses, which the modal offers too (its
 * variable shows the values the product's variants offer); all written inside the fixture transaction and rolled back. Nothing survives the run and no shop stock is read or moved. The user is the first Super User.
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

use Alfa\Component\Alfa\Administrator\Helper\EditorButtons;
use Joomla\CMS\Editor\Button\Button;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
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

echo "The editor buttons and their modals\n", str_repeat('=', 70), "\n";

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

    foreach (['option', 'view', 'layout', 'tmpl', 'modal', 'id', 'context', 'item', 'fields', 'editor', 'filter', 'list'] as $name) {
        $input->set($name, null);
    }

    foreach ($request as $name => $value) {
        $input->set($name, $value);
    }
};

/** An editor button's link as Alfa Commerce builds it for an editor on the screen of the request, or null for none. */
$buttonLink = static function (string $name, string $editor, array $disabled = []): ?array {
    foreach ((new ReflectionMethod(EditorButtons::class, 'buttons'))->invoke(null, $editor, $disabled) as $button) {
        if ($button instanceof Button && $button->getButtonName() === $name) {
            parse_str((string) parse_url((string) $button->get('link'), PHP_URL_QUERY), $query);

            return $query;
        }
    }

    return null;
};

/** A modal as its view renders it from the request: its HTML, and the view, or the failure. */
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

/** The elements of a modal that carry a token for the editor: data-html => data-id. */
$tokens = static function (string $html): array {
    preg_match_all('/<[^>]*\bdata-content-select\b[^>]*>/', $html, $tags);
    $out = [];

    foreach ($tags[0] as $tag) {
        preg_match('/data-html="([^"]*)"/', $tag, $token);
        preg_match('/data-id="(\d+)"/', $tag, $id);
        $out[html_entity_decode($token[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8')] = (int) ($id[1] ?? 0);
    }

    return $out;
};

/** The query of every link of a modal that leads to a view. */
$links = static function (string $html, string $view): array {
    preg_match_all('/href="([^"]*view=' . preg_quote($view, '/') . '[^"]*)"/', $html, $hrefs);
    $out = [];

    foreach ($hrefs[1] as $href) {
        parse_str((string) parse_url(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_QUERY), $query);
        $out[] = $query;
    }

    return $out;
};

/** The query of a modal's form action. */
$action = static function (string $html): array {
    preg_match('/<form action="([^"]*)"/', $html, $form);
    parse_str((string) parse_url(html_entity_decode($form[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_QUERY), $query);

    return $query;
};

/** The text of a modal's value cell for a field: what the row of that field holds after its name's buttons. */
$valueCell = static function (string $html, int $fieldId): ?string {
    if (preg_match('/data-id="' . $fieldId . '".*?<\/th>\s*<td>(.*?)<\/td>/s', $html, $cell) !== 1) {
        return null;
    }

    return trim(html_entity_decode(strip_tags($cell[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
};

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'EB' . $run);
$fx->begin();

try {
    $category = $fx->category(state: 1);
    $own = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $other = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $colour = $fx->choiceField(values: ['Red', 'Blue & Grey'], categoryId: $category);
    $size = $fx->choiceField(values: ['XL'], categoryId: $category);

    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET ' . $db->quoteName('informational') . ' = 1'
        . ' WHERE ' . $db->quoteName('id') . ' IN (' . (int) $colour['field_id'] . ', ' . (int) $size['field_id'] . ')',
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
    $colourId = (int) $colour['field_id'];
    $sizeId = (int) $size['field_id'];
    $toneId = (int) $tone['field_id'];

    // The run's fields, by the token their names carry.
    $mine = ['filter' => ['search' => strtolower('EB' . $run)]];
    $editor = 'jform_articletext';

    // [EB1] The button's first step, per screen.
    $steps = [];

    foreach ([
        'product' => ['option' => 'com_alfa', 'view' => 'item', 'layout' => 'edit', 'id' => $own],
        'section' => ['option' => 'com_alfa', 'view' => 'pagesection', 'layout' => 'edit', 'id' => 0],
        'article' => ['option' => 'com_content', 'view' => 'article', 'layout' => 'edit', 'id' => 1],
        'category' => ['option' => 'com_alfa', 'view' => 'category', 'layout' => 'edit', 'id' => $category],
        'manufacturer' => ['option' => 'com_alfa', 'view' => 'manufacturer', 'layout' => 'edit', 'id' => 0],
    ] as $screen => $request) {
        $onScreen($request);
        $query = $buttonLink(EditorButtons::FIELD, $editor);
        $steps[$screen] = $query === null ? null : [
            'view' => $query['view'] ?? '',
            'layout' => $query['layout'] ?? '',
            'context' => $query['context'] ?? '',
            'item' => (int) ($query['item'] ?? 0),
            'fields' => (int) ($query['fields'] ?? 0),
        ];
    }

    check('[EB1] ★ on a product\'s screen the button opens the fields of that product', $steps['product'], ['view' => 'itemfields', 'layout' => 'modal', 'context' => 'com_alfa.item', 'item' => $own, 'fields' => 0]);
    check('[EB1] ★ on a page section\'s screen the fields with no product', $steps['section'], ['view' => 'itemfields', 'layout' => 'modal', 'context' => 'com_alfa.pagesection', 'item' => 0, 'fields' => 0]);
    check(
        '[EB1] ★ in an article and in a category\'s or a manufacturer\'s description, the products first',
        [$steps['article'], $steps['category'], $steps['manufacturer']],
        [
            ['view' => 'items', 'layout' => 'modal', 'context' => 'com_content.article', 'item' => 0, 'fields' => 1],
            ['view' => 'items', 'layout' => 'modal', 'context' => 'com_alfa.category', 'item' => 0, 'fields' => 1],
            ['view' => 'items', 'layout' => 'modal', 'context' => 'com_alfa.manufacturer', 'item' => 0, 'fields' => 1],
        ],
    );
    $onScreen(['option' => 'com_alfa', 'view' => 'orders']);
    check('[EB1] on a screen whose texts do not run the content plugins it is not offered', $buttonLink(EditorButtons::FIELD, $editor), null);

    // [EB2] The products of the first step.
    $chooser = $modal('Items', ['fields' => 1, 'context' => 'com_content.article', 'editor' => $editor, 'filter' => ['search' => 'id:' . $own]]);
    check('[EB2] fixture: the products modal draws in this process', $chooser['error'], null);
    check(
        '[EB2] ★ a product\'s name leads to the fields of that product, carrying the screen and the editor',
        array_map(static fn (array $query): array => [$query['layout'] ?? '', (int) ($query['item'] ?? 0), $query['context'] ?? '', $query['editor'] ?? ''], $links($chooser['html'], 'itemfields')),
        [['modal', $own, 'com_content.article', $editor]],
    );
    check('[EB2] ★ and sends nothing to the editor itself', $tokens($chooser['html']), []);
    check(
        '[EB2] its search keeps the step: the form posts to the same products, for the same screen and editor',
        [($action($chooser['html'])['fields'] ?? ''), ($action($chooser['html'])['context'] ?? ''), ($action($chooser['html'])['editor'] ?? '')],
        ['1', 'com_content.article', $editor],
    );
    check('[EB2] the note says what the step is for', str_contains($chooser['html'], Text::_('COM_ALFA_ITEMS_MODAL_FIELDS_NOTE')), true);

    $record = $modal('Items', ['filter' => ['search' => 'id:' . $own]]);
    check(
        '[EB2] the same modal opened by a form\'s product field still picks the product by its id, and leads nowhere',
        [$record['error'], array_values($tokens($record['html'])), $links($record['html'], 'itemfields')],
        [null, [$own], []],
    );

    // [EB3] A product's own texts.
    $ownFields = $modal('Itemfields', ['context' => 'com_alfa.item', 'item' => $own, 'editor' => $editor] + $mine);
    check('[EB3] fixture: the fields modal draws in this process', $ownFields['error'], null);
    check(
        '[EB3] ★ each field, the one the customer chooses included, puts {afield ID} with no item=, its Value and Name buttons show=value and show=label',
        $tokens($ownFields['html']),
        [
            '{afield ' . $colourId . '}' => $colourId, '{afield ' . $colourId . ' show=value}' => $colourId, '{afield ' . $colourId . ' show=label}' => $colourId,
            '{afield ' . $sizeId . '}' => $sizeId, '{afield ' . $sizeId . ' show=value}' => $sizeId, '{afield ' . $sizeId . ' show=label}' => $sizeId,
            '{afield ' . $toneId . '}' => $toneId, '{afield ' . $toneId . ' show=value}' => $toneId, '{afield ' . $toneId . ' show=label}' => $toneId,
        ],
    );
    check(
        '[EB3] ★ a column shows this product\'s saved values in its order, or No value',
        [str_contains($ownFields['html'], Text::_('COM_ALFA_ITEMFIELDS_MODAL_VALUES')), $valueCell($ownFields['html'], $colourId), $valueCell($ownFields['html'], $sizeId)],
        [true, 'Blue & Grey, Red', Text::_('COM_ALFA_ITEMFIELDS_MODAL_NO_VALUE')],
    );
    check('[EB3] the note says the page\'s product shows its values', str_contains($ownFields['html'], Text::_('COM_ALFA_ITEMFIELDS_MODAL_NOTE_OWN')), true);

    $newProduct = $modal('Itemfields', ['context' => 'com_alfa.item', 'item' => 0, 'editor' => $editor] + $mine);
    check(
        '[EB3] a product not saved yet: the same variables, and no column',
        [array_keys($tokens($newProduct['html'])), str_contains($newProduct['html'], Text::_('COM_ALFA_ITEMFIELDS_MODAL_VALUES'))],
        [array_keys($tokens($ownFields['html'])), false],
    );

    // [EB4] A product chosen.
    $chosen = $modal('Itemfields', ['context' => 'com_content.article', 'item' => $other, 'editor' => $editor] + $mine);
    check(
        '[EB4] ★ each field puts {afield ID item=ID}',
        array_keys($tokens($chosen['html'])),
        [
            '{afield ' . $colourId . ' item=' . $other . '}', '{afield ' . $colourId . ' show=value item=' . $other . '}', '{afield ' . $colourId . ' show=label item=' . $other . '}',
            '{afield ' . $sizeId . ' item=' . $other . '}', '{afield ' . $sizeId . ' show=value item=' . $other . '}', '{afield ' . $sizeId . ' show=label item=' . $other . '}',
            '{afield ' . $toneId . ' item=' . $other . '}', '{afield ' . $toneId . ' show=value item=' . $other . '}', '{afield ' . $toneId . ' show=label item=' . $other . '}',
        ],
    );
    check(
        '[EB4] ★ the column shows the chosen product\'s values',
        [$valueCell($chosen['html'], $colourId), $valueCell($chosen['html'], $sizeId)],
        ['Red', 'XL'],
    );
    check(
        '[EB4] the note names the product, and another product can be chosen for the same screen and editor',
        [
            str_contains($chosen['html'], htmlspecialchars((string) ($chosen['view']->modalItemName ?? '#'), ENT_QUOTES, 'UTF-8')),
            array_map(static fn (array $query): array => [(int) ($query['fields'] ?? 0), $query['context'] ?? '', $query['editor'] ?? ''], $links($chosen['html'], 'items')),
        ],
        [true, [[1, 'com_content.article', $editor]]],
    );

    // [EB5] A page section's body.
    $section = $modal('Itemfields', ['context' => 'com_alfa.pagesection', 'item' => 0, 'editor' => $editor] + $mine);
    check(
        '[EB5] ★ a section\'s field names the page\'s product: no item=, no column, and a product can be chosen',
        [
            array_keys($tokens($section['html'])),
            str_contains($section['html'], Text::_('COM_ALFA_ITEMFIELDS_MODAL_VALUES')),
            \count($links($section['html'], 'items')),
        ],
        [array_keys($tokens($ownFields['html'])), false, 1],
    );

    $sectionChosen = $modal('Itemfields', ['context' => 'com_alfa.pagesection', 'item' => $other, 'editor' => $editor] + $mine);
    check(
        '[EB5] ★ with one product chosen there, item=ID, and the page\'s product can be named again',
        [
            array_keys($tokens($sectionChosen['html'])),
            array_map(static fn (array $query): int => (int) ($query['item'] ?? 0), $links($sectionChosen['html'], 'itemfields')),
        ],
        [array_keys($tokens($chosen['html'])), [0]],
    );

    // [EB6] A text of no product, no product chosen.
    $none = $modal('Itemfields', ['context' => 'com_content.article', 'item' => 0, 'editor' => $editor] + $mine);
    check(
        '[EB6] no field to put, and the products offered for the same screen and editor',
        [$tokens($none['html']), array_map(static fn (array $query): array => [(int) ($query['fields'] ?? 0), $query['context'] ?? ''], $links($none['html'], 'items'))],
        [[], [[1, 'com_content.article']]],
    );

    // [EB7] The fields modal's own address.
    check(
        '[EB7] the fields modal\'s search, ordering and pages keep the screen, the product and the editor',
        [($action($chosen['html'])['context'] ?? ''), (int) ($action($chosen['html'])['item'] ?? 0), ($action($chosen['html'])['editor'] ?? ''), ($action($chosen['html'])['modal'] ?? '')],
        ['com_content.article', $other, $editor, '1'],
    );

    // [EB8] The Alfa product button.
    $offered = [];

    foreach ([
        'article' => ['option' => 'com_content', 'view' => 'article', 'layout' => 'edit', 'id' => 1],
        'product' => ['option' => 'com_alfa', 'view' => 'item', 'layout' => 'edit', 'id' => $own],
        'module' => ['option' => 'com_modules', 'view' => 'module', 'layout' => 'edit', 'id' => 1],
    ] as $screen => $request) {
        $onScreen($request);
        $query = $buttonLink(EditorButtons::PRODUCT, $editor);
        $offered[$screen] = $query === null ? null : [$query['view'] ?? '', $query['layout'] ?? '', (int) ($query['fields'] ?? 0), $query['editor'] ?? ''];
    }

    check(
        '[EB8] ★ the Alfa product button is offered on every editor of the administrator, and opens the products for that editor',
        $offered,
        ['article' => ['items', 'modal', 0, $editor], 'product' => ['items', 'modal', 0, $editor], 'module' => ['items', 'modal', 0, $editor]],
    );

    // [EB9] Its products.
    $products = $modal('Items', ['editor' => $editor, 'filter' => ['search' => 'id:' . $own]]);
    check('[EB9] fixture: the products modal draws in this process', $products['error'], null);
    check('[EB9] ★ a product\'s name puts {aitem ID}, by the product\'s number', $tokens($products['html']), ['{aitem ' . $own . '}' => $own]);
    $withVariants = $modal('Items', ['editor' => $editor, 'filter' => ['search' => 'id:' . $variants]]);
    check(
        '[EB9] ★ each published variant under it puts {aitem ID variant=ID}; an unpublished one is not offered',
        $tokens($withVariants['html']),
        ['{aitem ' . $variants . '}' => $variants, '{aitem ' . $variants . ' variant=' . $grey . '}' => $variants],
    );
    check(
        '[EB9] ★ the categories are offered for the same editor, and the search keeps the editor',
        [
            array_map(static fn (array $query): array => [$query['layout'] ?? '', $query['editor'] ?? ''], $links($products['html'], 'categories')),
            ($action($products['html'])['editor'] ?? ''),
            ($action($products['html'])['fields'] ?? ''),
        ],
        [[['modal', $editor]], $editor, ''],
    );
    check('[EB9] the note says what the token shows', str_contains($products['html'], Text::_('COM_ALFA_ITEMS_MODAL_TOKEN_NOTE')), true);

    // [EB10] Its categories.
    $categories = $modal('Categories', ['editor' => $editor, 'filter' => ['search' => 'id:' . $category]]);
    check('[EB10] fixture: the categories modal draws in this process', $categories['error'], null);
    check('[EB10] ★ a category\'s name puts {acategory ID}, by the category\'s number', $tokens($categories['html']), ['{acategory ' . $category . '}' => $category]);
    check(
        '[EB10] ★ the choices above the list are written into it by the page\'s script: the name carries its base, the choices their options',
        [
            str_contains($categories['html'], 'data-variable-base="acategory ' . $category . '"'),
            preg_match_all('/data-variable-option="(count|order|featured|link)"/', $categories['html']),
            $app->getDocument()->getWebAssetManager()->isAssetActive('script', 'com_alfa.variable-options'),
        ],
        [true, 4, true],
    );
    check(
        '[EB10] ★ the products are offered back for the same editor, and the search keeps the editor',
        [
            array_map(static fn (array $query): array => [$query['layout'] ?? '', $query['editor'] ?? '', (int) ($query['fields'] ?? 0)], $links($categories['html'], 'items')),
            ($action($categories['html'])['editor'] ?? ''),
        ],
        [[['modal', $editor, 0]], $editor],
    );

    // [EB11] A button the editor's field leaves out.
    $onScreen(['option' => 'com_alfa', 'view' => 'item', 'layout' => 'edit', 'id' => $own]);
    check(
        '[EB11] a button the editor\'s field leaves out by its name is not offered',
        [$buttonLink(EditorButtons::FIELD, $editor, [EditorButtons::FIELD]), $buttonLink(EditorButtons::PRODUCT, $editor, [EditorButtons::PRODUCT]), $buttonLink(EditorButtons::PRODUCT, $editor, [EditorButtons::FIELD]) !== null],
        [null, null, true],
    );
} finally {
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

echo "\neditor buttons: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
