<?php

/**
 * THE EDITOR'S LINK WINDOW LISTS THE SHOP'S PRODUCTS, CATEGORIES AND MANUFACTURERS, AS IT LISTS ARTICLES.
 *
 * Joomla's TinyMCE Link window (Link, then Browse) lists in tabs the link sources the editor's buttons register
 * (editor-link-providers): each tab opens a list in a frame, and a click on a row sends the row's link to the window
 * (modal-content-select, joomla:content-select with the row's data-uri), which puts it in the address box. System -
 * Alfa Commerce Sync registers three, Product, Category and Manufacturer (Alfasync::onEditorButtonsSetup(),
 * EditorLinks), opening the modal layouts of the products, categories and manufacturers lists. The products' modal is
 * also the Related tab's product picker (the field Modal_Item), which must work as before.
 *
 *   [LP1] ★ the plugin listens to the editor's buttons set up below Joomla's normal priority, so its tabs come after
 *         those of Joomla's buttons, whose plugins listen at the normal one.
 *   [LP2] ★ the tabs, as an editor of the administrator sets its buttons up for a Super User (Joomla's ButtonsRegistry,
 *         the plugin listening as on a web request): Product, Category and Manufacturer, in that order, after every
 *         tab of Joomla's buttons (Article, Contact, Menu where those plugins are on), each with its words (Product,
 *         Category, Manufacturer in en-GB), its icon, select=content and its list's modal address; Joomla's tabs as
 *         their plugins set them; a second editor on the page changes nothing; no button is added for them.
 *   [LP3] ★ who: nothing on the site; nothing in the administrator for a user who may not manage Alfa Commerce (a guest,
 *         or one with only the products' view permission and not core.manage); a user who may manage it and open the
 *         products and categories lists but not the manufacturers list has Product and Category alone.
 *   [LP4] the keys: three, distinct, none of Joomla's (article, contact, menu, media) nor Alfa Spotlight's button
 *         (alfaspotlight), nor any key another source set on this site.
 *   [LP5] ★ the links: a product's names its number and the category it goes through (0 for none), a category's the
 *         page of its products, a manufacturer's its page; numbers only, no alias and no language; a tab's address is
 *         its list's modal layout in the component frame with modal=1.
 *   [LP6] ★ the rows: each modal asks for modal-content-select, and the name of each row carries data-content-select,
 *         its type (com_alfa.item, com_alfa.category, com_alfa.manufacturer), data-id, data-title and data-uri built by
 *         EditorLinks; Joomla's Link window still reads editor-link-providers and puts the message's uri in the box.
 *   [LP7] ★ the Related tab's picker as before: the field opens the products' modal at its address (view=items,
 *         layout=modal, tmpl=component, modal=1 and the form token), the same list the Product tab opens; its rows
 *         still carry com_alfa.item, data-id and data-title, the two values Joomla's field script reads.
 *
 * Nothing is written: the tabs are set on this process's document, the users are this process's, the files are read.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/link-picker-suite.php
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

use Alfa\Component\Alfa\Administrator\Field\Modal\ItemField;
use Alfa\Component\Alfa\Administrator\Service\Catalog\EditorLinks;
use Alfa\Plugin\System\Alfasync\Extension\Alfasync;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Editor\Button\ButtonsRegistry;
use Joomla\CMS\Event\Editor\EditorButtonsSetupEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Event\Dispatcher;
use Joomla\Event\Priority;
use Joomla\Session\SessionInterface;

CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
// English, whatever the site's administrator language: LP2 reads the tabs' words.
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));
$app->loadDocument();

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

echo "The editor's Link window lists the shop's products, categories and manufacturers\n", str_repeat('=', 70), "\n";

if (!PluginHelper::isEnabled('system', 'alfasync')) {
    fwrite(STDERR, "System - Alfa Commerce Sync (plg_system_alfasync) is not installed and enabled on this site.\n");
    exit(2);
}

$plugin = $app->bootPlugin('alfasync', 'system');
$alfaKeys = array_keys(EditorLinks::SOURCES);
$document = $app->getDocument();

/** The link sources the document holds, emptied first when asked. */
$sources = static fn (): array => (array) ($document->getScriptOptions('editor-link-providers') ?: []);
$clear = static function () use ($document): void {
    $document->addScriptOptions('editor-link-providers', [], false);
};

/**
 * One editor's buttons set up as Joomla's editor sets them up (Editor::getButtons()): a fresh dispatcher holding the
 * system plugin first, as the application's dispatcher holds the system plugins before an editor imports its buttons'
 * plugins into it, then ButtonsRegistry::initRegistry(), which imports them and dispatches the event.
 *
 * @return string[] The names of the buttons the editor got.
 */
$setUp = static function (string $editorId) use ($plugin): array {
    $dispatcher = new Dispatcher();
    $dispatcher->addSubscriber($plugin);
    $registry = (new ButtonsRegistry())->setDispatcher($dispatcher)->initRegistry([
        'editorType' => 'tinymce',
        'disabledButtons' => [],
        'editorId' => $editorId,
        'asset' => 0,
        'author' => 0,
    ]);

    return array_map(static fn ($button): string => (string) $button->getButtonName(), $registry->getAll());
};

/** The plugin's handler alone, for one editor, as the given application and user. */
$handle = static function (User $user, ?object $application = null) use ($app, $plugin): void {
    $app->loadIdentity($user);

    if ($application !== null) {
        $plugin->setApplication($application);
    }

    try {
        $plugin->onEditorButtonsSetup(new EditorButtonsSetupEvent('onEditorButtonsSetup', [
            'subject' => new ButtonsRegistry(),
            'editorType' => 'tinymce',
            'disabledButtons' => [],
            'editorId' => 'jform_articletext',
        ]));
    } finally {
        $plugin->setApplication($app);
        $app->loadIdentity(new User(0));
    }
};

/** A user who holds exactly these permissions (User::authorise()), whatever the site's groups grant. */
$holding = static fn (array $grants): User => new class ($grants) extends User {
    /** @param string[] $grants */
    public function __construct(private array $grants)
    {
        parent::__construct(0);
        $this->id = 0;
        $this->guest = 0;
    }

    public function authorise($action, $assetname = null)
    {
        return \in_array($action, $this->grants, true);
    }
};

// A Super User, who holds every permission without a grant: the first one not blocked, of a group with core.admin.
$db = $container->get('DatabaseDriver');
$superGroups = array_values(array_filter(
    array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__usergroups'))->loadColumn() ?: []),
    static fn (int $groupId): bool => (bool) Access::checkGroup($groupId, 'core.admin'),
));
$superId = $superGroups === [] ? 0 : (int) $db->setQuery(
    'SELECT m.user_id FROM ' . $db->quoteName('#__user_usergroup_map', 'm')
    . ' INNER JOIN ' . $db->quoteName('#__users', 'u') . ' ON u.id = m.user_id'
    . ' WHERE u.block = 0 AND m.group_id IN (' . implode(',', $superGroups) . ') ORDER BY m.user_id',
    0,
    1,
)->loadResult();

// [LP1] The priority.
echo "\n[LP1] the plugin listens after Joomla's buttons\n";

try {
    $subscribed = Alfasync::getSubscribedEvents()['onEditorButtonsSetup'] ?? null;
    $check('[LP1] ★ onEditorButtonsSetup is subscribed to onEditorButtonsSetup, below Joomla\'s normal priority', [
        \is_array($subscribed) ? $subscribed[0] : $subscribed,
        \is_array($subscribed) && ($subscribed[1] ?? Priority::NORMAL) < Priority::NORMAL,
    ], ['onEditorButtonsSetup', true]);
} catch (Throwable $e) {
    $stopped('LP1', $e);
}

// [LP2] The tabs, for a Super User.
echo "\n[LP2] the tabs, as an editor sets its buttons up for a Super User\n";

try {
    if ($superId <= 0) {
        echo "  skip  [LP2] the site has no Super User who is not blocked\n";
    } else {
        $app->loadIdentity(new User($superId));
        $clear();

        try {
            $buttons = $setUp('jform_articletext');
            $first = $sources();
            $setUp('jform_introtext');
            $second = $sources();
        } finally {
            $app->loadIdentity(new User(0));
        }

        $keys = array_keys($first);
        $joomlaKeys = array_values(array_diff($keys, $alfaKeys));
        echo '        Joomla\'s tabs here: ' . ($joomlaKeys === [] ? 'none (the Article, Contact and Menu buttons are off)' : implode(', ', $joomlaKeys)) . "\n";

        $check('[LP2] ★ Product, Category and Manufacturer, in that order, after every tab of Joomla\'s buttons', array_slice($keys, -3), $alfaKeys);
        $check('[LP2] ★ Joomla\'s tabs come first, each as its plugin sets it (a title, an icon, its own list, select=content)', array_map(
            static fn (array $source): bool => ($source['title'] ?? '') !== '' && ($source['src'] ?? '') !== '' && ($source['select'] ?? '') === 'content' && !str_contains((string) $source['src'], 'com_alfa'),
            array_intersect_key($first, array_flip($joomlaKeys)),
        ), array_fill_keys($joomlaKeys, true));
        $check('[LP2] ★ each tab: its words, its icon, select=content and its list\'s modal address', array_intersect_key($first, array_flip($alfaKeys)), [
            'alfa_product' => ['title' => 'Product', 'icon' => 'cube', 'src' => 'index.php?option=com_alfa&view=items&layout=modal&tmpl=component&modal=1', 'select' => 'content'],
            'alfa_category' => ['title' => 'Category', 'icon' => 'folder', 'src' => 'index.php?option=com_alfa&view=categories&layout=modal&tmpl=component&modal=1', 'select' => 'content'],
            'alfa_manufacturer' => ['title' => 'Manufacturer', 'icon' => 'briefcase', 'src' => 'index.php?option=com_alfa&view=manufacturers&layout=modal&tmpl=component&modal=1', 'select' => 'content'],
        ]);
        $check('[LP2] a second editor on the page changes nothing', $second, $first);
        $check('[LP2] no editor button is added for the tabs', array_values(array_filter($buttons, static fn (string $name): bool => str_contains($name, 'alfasync') || \in_array($name, $alfaKeys, true))), []);
    }
} catch (Throwable $e) {
    $stopped('LP2', $e);
}

// [LP3] Who gets them.
echo "\n[LP3] who gets the tabs\n";

try {
    $clear();
    $handle(new User(0), $container->get(SiteApplication::class));
    $check('[LP3] ★ nothing on the site', $sources(), []);

    $clear();
    $handle(new User(0));
    $check('[LP3] ★ nothing in the administrator for a guest', $sources(), []);

    $clear();
    $handle($holding(['alfa.items.view', 'alfa.categories.view', 'alfa.manufacturers.view']));
    $check('[LP3] ★ nothing for a user who may open the lists but not manage Alfa Commerce (core.manage)', $sources(), []);

    $clear();
    $handle($holding(['core.manage', 'alfa.items.view', 'alfa.categories.view']));
    $check('[LP3] ★ a user who may manage Alfa Commerce and open the products and categories lists, not the manufacturers list: Product and Category alone', array_keys($sources()), ['alfa_product', 'alfa_category']);

    $clear();
    $handle($holding(['core.manage']));
    $check('[LP3] a user who may manage Alfa Commerce but open none of the three lists: nothing', $sources(), []);
    $clear();
} catch (Throwable $e) {
    $stopped('LP3', $e);
}

// [LP4] The keys.
echo "\n[LP4] the keys\n";

try {
    $taken = ['article', 'contact', 'menu', 'media', 'alfaspotlight'];
    $check('[LP4] three keys, distinct', [\count($alfaKeys), \count(array_unique($alfaKeys))], [3, 3]);
    $check('[LP4] none is Joomla\'s (article, contact, menu, media) nor Alfa Spotlight\'s button', array_values(array_intersect($alfaKeys, $taken)), []);
    $check('[LP4] none is a key another source set on this site (LP2)', array_values(array_intersect($alfaKeys, $joomlaKeys ?? [])), []);
} catch (Throwable $e) {
    $stopped('LP4', $e);
}

// [LP5] The links.
echo "\n[LP5] the links\n";

try {
    $check('[LP5] ★ a product\'s link: its number and the category it goes through', EditorLinks::product(itemId: 12, categoryId: 3), 'index.php?option=com_alfa&view=item&id=12&category_id=3');
    $check('[LP5] a product that goes through no category: category_id=0, as the shop\'s lists write it', [EditorLinks::product(itemId: 12, categoryId: 0), EditorLinks::product(itemId: 12, categoryId: -4)], [
        'index.php?option=com_alfa&view=item&id=12&category_id=0',
        'index.php?option=com_alfa&view=item&id=12&category_id=0',
    ]);
    $check('[LP5] ★ a category\'s link: the page of its products', EditorLinks::category(categoryId: 3), 'index.php?option=com_alfa&view=items&category_id=3');
    $check('[LP5] ★ a manufacturer\'s link: its page', EditorLinks::manufacturer(manufacturerId: 5), 'index.php?option=com_alfa&view=manufacturer&id=5');
    $check('[LP5] numbers only: no alias, no language', array_map(
        static fn (string $link): bool => preg_match('/[?&](alias|lang|Itemid)=/', $link) === 0 && preg_match('/^index\.php\?option=com_alfa&view=[a-z]+(&[a-z_]+=\d+)+$/', $link) === 1,
        [EditorLinks::product(itemId: 7, categoryId: 2), EditorLinks::category(categoryId: 2), EditorLinks::manufacturer(manufacturerId: 9)],
    ), [true, true, true]);
    $check('[LP5] a product\'s link goes through the category its row names: its main one when that category\'s page opens (CategoryAncestry::linkCategory())', [
        EditorLinks::productCategory(row: (object) ['id_category_default' => 0, 'categories' => []]),
    ], [0]);
    $check('[LP5] a tab\'s address: its list\'s modal layout, in the component frame, with modal=1', array_map(
        static fn (string $view): string => EditorLinks::pickerAddress(view: $view),
        ['items', 'categories', 'manufacturers'],
    ), [
        'index.php?option=com_alfa&view=items&layout=modal&tmpl=component&modal=1',
        'index.php?option=com_alfa&view=categories&layout=modal&tmpl=component&modal=1',
        'index.php?option=com_alfa&view=manufacturers&layout=modal&tmpl=component&modal=1',
    ]);
} catch (Throwable $e) {
    $stopped('LP5', $e);
}

// [LP6] The rows of the three modals, and Joomla's Link window.
echo "\n[LP6] the rows\n";

/** The name of a modal's row as its template writes it: from its <a class="select-link" to its </a>. */
$rowAnchor = static function (string $source): string {
    return preg_match('/<a class="select-link".*?<\/a>/s', $source, $match) === 1 ? $match[0] : '';
};

try {
    $modals = [
        'items' => ['com_alfa.item', 'EditorLinks::product('],
        'categories' => ['com_alfa.category', 'EditorLinks::category('],
        'manufacturers' => ['com_alfa.manufacturer', 'EditorLinks::manufacturer('],
    ];

    foreach ($modals as $view => [$type, $builder]) {
        $source = (string) @file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/' . $view . '/modal.php');
        $anchor = $rowAnchor($source);
        $check("[LP6] ★ {$view}: the modal asks for modal-content-select", str_contains($source, "useScript('modal-content-select')"), true);
        $check("[LP6] ★ {$view}: the row's name carries data-content-select, {$type}, data-id, data-title and data-uri", [
            str_contains($anchor, ' data-content-select ') && str_contains($anchor, 'data-content-type="' . $type . '"'),
            str_contains($anchor, 'data-id="'),
            str_contains($anchor, 'data-title="'),
            str_contains($anchor, 'data-uri="'),
        ], [true, true, true, true]);
        $check("[LP6] ★ {$view}: data-uri is the record's link built by EditorLinks", str_contains($source, $builder), true);
    }

    $picker = (string) @file_get_contents(JPATH_ROOT . '/media/plg_editors_tinymce/js/linkpicker.js');

    if ($picker === '') {
        echo "  skip  [LP6] Joomla's Link window (media/plg_editors_tinymce/js/linkpicker.js) is not on this site: Joomla before 6.2\n";
    } else {
        $check('[LP6] ★ Joomla\'s Link window reads editor-link-providers and puts the message\'s uri in the box', [
            str_contains($picker, "getOptions('editor-link-providers'"),
            str_contains($picker, "'joomla:content-select'"),
            str_contains($picker, 'url: event.data.uri'),
        ], [true, true, true]);
    }
} catch (Throwable $e) {
    $stopped('LP6', $e);
}

// [LP7] The Related tab's picker.
echo "\n[LP7] the Related tab's picker as before\n";

try {
    $field = new ItemField(new Form('linkpicker'));
    $field->setup(new SimpleXMLElement('<field name="item" type="Modal_Item"/>'), '');
    $urls = (new ReflectionProperty($field, 'urls'))->getValue($field);
    parse_str((string) parse_url((string) ($urls['select'] ?? ''), PHP_URL_QUERY), $query);
    $check('[LP7] ★ the field opens the products\' modal at its address, with the form token', $query, [
        'option' => 'com_alfa',
        'view' => 'items',
        'layout' => 'modal',
        'tmpl' => 'component',
        'modal' => '1',
        Session::getFormToken() => '1',
    ]);
    parse_str((string) parse_url(EditorLinks::pickerAddress(view: 'items'), PHP_URL_QUERY), $tab);
    $check('[LP7] the Product tab opens the same list', array_diff_key($query, [Session::getFormToken() => true]), $tab);

    $fieldScript = (string) @file_get_contents(JPATH_ROOT . '/media/system/js/fields/modal-content-select-field.js');
    $check('[LP7] ★ Joomla\'s field script reads the row\'s number and name only (data.id, data.title)', [
        str_contains($fieldScript, 'data.id || data.value'),
        str_contains($fieldScript, 'data.title'),
        str_contains($fieldScript, 'data.uri'),
    ], [true, true, false]);
} catch (Throwable $e) {
    $stopped('LP7', $e);
}

echo "\nlink picker: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
