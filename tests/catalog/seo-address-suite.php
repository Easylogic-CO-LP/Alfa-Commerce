<?php

/**
 * THE SEO PREVIEW SHOWS THE ADDRESS THE PAGE HAS IN THE TAB'S LANGUAGE, AS THE SITE NAMES IT ONCE THE RECORD IS SAVED
 * AS THE FORM HAS IT.
 *
 *   SA1  ★ a saved product, in each content language: the preview's address is the site's link to its page in that
 *        language, through the category the shop's links to it go through; with Joomla's language filter on, each
 *        language's address is its own;
 *   SA2  ★ an alias typed in a product's tab: the address keeps the product's category path and ends with the alias
 *        the save makes of the one typed;
 *   SA3  ★ a saved category, in each language: its page's address; an alias typed: its parent's page with the alias
 *        below it; the site's router names a category with an alias of its own (id:alias) on the category's own part
 *        only, and its plain link as before;
 *   SA4  ★ a record not saved yet: a product in the categories the form gives it is below the page of the category
 *        its links go through, a category below its parent's page; with no alias yet, nor a name, the page it is to
 *        be under;
 *   SA5  ★ a site of one language (Joomla's language filter off): the address names no language;
 *   SA6  ★ the form's categories reach the preview: the edit forms give them to the layout, the layout names their
 *        fields to the script, the script sends them and follows their change, the controller reads them; nothing
 *        swaps a saved alias in the address any more.
 *
 * Reads and builds addresses only: a product and a category of the shop are read as they are saved, the language
 * filter is attached to the site's router as an administrator page attaches it, and the filter's flag is set in this
 * process alone and put back at the end; nothing is written to the database. The arms of a saved record are skipped,
 * naming why, where the shop has no such record, and the arms of a page below another where the shop has no menu item
 * (Joomla then names its pages by their view).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/seo-address-suite.php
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

use Alfa\Component\Alfa\Administrator\Controller\SeoController;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryAncestry;
use Alfa\Component\Alfa\Administrator\Service\Catalog\EditorLinks;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Event\Application\AfterInitialiseEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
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

\define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got:  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n        want: " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};
$skip = static function (string $what, string $why): void {
    echo "  SKIP  {$what}: {$why}\n";
};

$db = $container->get(DatabaseInterface::class);
$controller = new SeoController();

// The language filter on the site's router, as an administrator page attaches it: its links name each language.
if (PluginHelper::isEnabled('system', 'languagefilter')) {
    PluginHelper::importPlugin('system', 'languagefilter', true, $app->getDispatcher());
    $app->getDispatcher()->dispatch('onAfterInitialise', new AfterInitialiseEvent('onAfterInitialise', ['subject' => $app]));
}

Multilanguage::isEnabled($app);
$keptFilter = Multilanguage::$enabled;

$codes = array_map('strval', array_keys(LanguageHelper::getLanguages('lang_code')));
$suffix = (int) $app->get('sef_suffix', 0) === 1 ? '.html' : '';

// The site's link to a page in a language, as the language filter links each language's page.
$site = static fn (string $link, string $code): string => Route::link(
    client: 'site',
    url: $link . (Multilanguage::isEnabled() && $code !== '' ? '&lang=' . $code : ''),
    xhtml: false,
    absolute: true,
);

// A page's address with one part more below it, before the suffix, as the router puts a page below another.
$below = static function (string $page, string $alias) use ($suffix): string {
    if ($suffix !== '' && str_ends_with($page, $suffix)) {
        $page = substr($page, 0, -\strlen($suffix));
    }

    return rtrim($page, '/') . '/' . $alias . $suffix;
};

// An address's last part, without the suffix.
$last = static function (string $address) use ($suffix): string {
    $path = rtrim((string) parse_url($address, PHP_URL_PATH), '/');

    if ($suffix !== '' && str_ends_with($path, $suffix)) {
        $path = substr($path, 0, -\strlen($suffix));
    }

    $parts = explode('/', $path);

    return rawurldecode((string) end($parts));
};

// The preview's address for a record in a tab.
$preview = static fn (array $args): string => (string) $controller->getResultObject(...$args)->url;
$tagOf = static fn (string $code): string => MultilingualHelper::normaliseTag(tag: $code);
$saved = static fn (int $id, string $table, string $key, string $field, string $code): string => MultilingualHelper::getTranslatedValue(
    id: $id,
    tableName: $table,
    primaryColumnName: $key,
    field: $field,
    langTag: $code,
);

// A shop with a menu item names its pages by their menu item's path, else by their view (component/alfa/...).
$shopPage = $site(EditorLinks::category(categoryId: 0), $codes[0] ?? '');
$menued = !str_contains($shopPage, '/component/') && !str_contains($shopPage, 'option=com_alfa');
$noMenu = 'the shop has no menu item here: Joomla names its pages by their view, not one below another';

// A published product of the shop whose page is not a menu item of its own: an alias in every language, as a save
// makes it, the category its links go through, and its page's address ending with its alias.
$product = null;

foreach (
    $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName(['id', 'id_category_default']))
            ->from($db->quoteName('#__alfa_items'))
            ->where($db->quoteName('state') . ' = 1')
            ->where($db->quoteName('id_category_default') . ' > 0')
            ->order($db->quoteName('id'))
            ->setLimit(200),
    )->loadObjectList() as $row
) {
    $id = (int) $row->id;
    $categories = array_map('intval', AlfaHelper::getAssocsFromDb($id, '#__alfa_items_categories', 'item_id', 'category_id'));
    $through = CategoryAncestry::linkCategory(default: (int) $row->id_category_default, categoryIds: $categories);
    $tabs = [];

    foreach ($codes as $code) {
        $alias = $saved($id, '#__alfa_items', 'id_item', 'alias', $code);
        $address = $site(EditorLinks::product(itemId: $id, categoryId: $through), $code);

        if ($through <= 0 || $alias === '' || $last($address) !== $alias || MultilingualHelper::aliasOf(text: $alias, langCode: $code) !== $alias) {
            continue 2;
        }

        $tabs[$code] = ['alias' => $alias, 'name' => $saved($id, '#__alfa_items', 'id_item', 'name', $code), 'address' => $address];
    }

    $product = ['id' => $id, 'main' => (int) $row->id_category_default, 'categories' => $categories, 'through' => $through, 'tabs' => $tabs];

    break;
}

// A published category below another whose page is not a menu item of its own, likewise.
$category = null;

foreach (
    $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName(['id', 'parent_id']))
            ->from($db->quoteName('#__alfa_categories'))
            ->where($db->quoteName('state') . ' = 1')
            ->where($db->quoteName('parent_id') . ' > 0')
            ->order($db->quoteName('id'))
            ->setLimit(200),
    )->loadObjectList() as $row
) {
    $id = (int) $row->id;
    $tabs = [];

    foreach ($codes as $code) {
        $alias = $saved($id, '#__alfa_categories', 'id_category', 'alias', $code);
        $address = $site(EditorLinks::category(categoryId: $id), $code);

        if ($alias === '' || $last($address) !== $alias || MultilingualHelper::aliasOf(text: $alias, langCode: $code) !== $alias) {
            continue 2;
        }

        $tabs[$code] = ['alias' => $alias, 'name' => $saved($id, '#__alfa_categories', 'id_category', 'name', $code), 'address' => $address];
    }

    $category = ['id' => $id, 'parent' => (int) $row->parent_id, 'tabs' => $tabs];

    break;
}

$noProduct = 'the shop has no published product here with an alias in every language and a page of its own path';
$noCategory = 'the shop has no published category below another here with an alias in every language and a page of its own path';
$typed = 'Proof Typed Alias 2';

try {
    // ── SA1 ───────────────────────────────────────────────────────────────────
    echo "SA1 a saved product, in each language\n";

    if ($product !== null) {
        $shown = [];
        $want = [];

        foreach ($product['tabs'] as $code => $tab) {
            $shown[$code] = $preview([
                'itemId' => $product['id'], 'title' => $tab['name'], 'alias' => $tab['alias'], 'itemType' => 'item',
                'language' => $tagOf($code), 'category' => $product['main'], 'categories' => $product['categories'],
            ]);
            $want[$code] = $tab['address'];
        }

        $check('SA1 ★ each tab shows the site\'s link to the product\'s page in its language, through the category its links go through (product ' . $product['id'] . ')', $shown, $want);

        if (Multilanguage::isEnabled() && \count($codes) > 1) {
            $check('SA1 ★ the language filter on: each language\'s address is its own', \count(array_unique($shown)), \count($codes));
        } else {
            $skip('SA1 each language\'s address its own', 'one content language, or the language filter off');
        }
    } else {
        $skip('SA1 a saved product', $noProduct);
    }

    // ── SA2 ───────────────────────────────────────────────────────────────────
    echo "SA2 an alias typed in a product's tab\n";

    if ($product !== null && $menued) {
        $shown = [];
        $want = [];

        foreach ($product['tabs'] as $code => $tab) {
            $shown[$code] = $preview([
                'itemId' => $product['id'], 'title' => $tab['name'], 'alias' => $typed, 'itemType' => 'item',
                'language' => $tagOf($code), 'category' => $product['main'], 'categories' => $product['categories'],
            ]);
            $want[$code] = $below($site(EditorLinks::category(categoryId: $product['through']), $code), MultilingualHelper::aliasOf(text: $typed, langCode: $tagOf($code)));
        }

        $check('SA2 ★ the category path stays, the last part is the alias the save makes of the one typed', $shown, $want);
    } else {
        $skip('SA2 an alias typed in a product\'s tab', $product === null ? $noProduct : $noMenu);
    }

    // ── SA3 ───────────────────────────────────────────────────────────────────
    echo "SA3 a saved category\n";

    if ($category !== null) {
        $shown = [];
        $want = [];

        foreach ($category['tabs'] as $code => $tab) {
            $shown[$code] = $preview([
                'itemId' => $category['id'], 'title' => $tab['name'], 'alias' => $tab['alias'], 'itemType' => 'category',
                'language' => $tagOf($code), 'category' => $category['parent'],
            ]);
            $want[$code] = $tab['address'];
        }

        $check('SA3 ★ each tab shows the site\'s link to the category\'s page in its language (category ' . $category['id'] . ')', $shown, $want);

        if ($menued) {
            $shown = [];
            $want = [];
            $named = [];
            $plain = [];

            foreach ($category['tabs'] as $code => $tab) {
                $made = MultilingualHelper::aliasOf(text: $typed, langCode: $tagOf($code));
                $parentPage = $site(EditorLinks::category(categoryId: $category['parent']), $code);
                $shown[$code] = $preview([
                    'itemId' => $category['id'], 'title' => $tab['name'], 'alias' => $typed, 'itemType' => 'category',
                    'language' => $tagOf($code), 'category' => $category['parent'],
                ]);
                $want[$code] = $below($parentPage, $made);
                $named[$code] = $site('index.php?option=com_alfa&view=items&category_id=' . $category['id'] . ':' . $made, $code) === $below($parentPage, $made);
                $plain[$code] = $site(EditorLinks::category(categoryId: $category['id']), $code) === $tab['address'];
            }

            $check('SA3 ★ an alias typed: the parent\'s page with the alias the save makes below it', $shown, $want);
            $check(
                'SA3 ★ the router names a category with an alias of its own on its own part only, and its plain link as before',
                [array_values(array_unique($named)), array_values(array_unique($plain))],
                [[true], [true]],
            );
        } else {
            $skip('SA3 an alias typed in a category\'s tab', $noMenu);
        }
    } else {
        $skip('SA3 a saved category', $noCategory);
    }

    // ── SA4 ───────────────────────────────────────────────────────────────────
    echo "SA4 a record not saved yet\n";

    if ($menued) {
        $under = $product['through'] ?? $category['id'] ?? 0;
        $shown = [];
        $want = [];

        foreach ($codes as $code) {
            $tag = $tagOf($code);
            $page = $site(EditorLinks::category(categoryId: $under), $code);
            $shown[$code] = [
                $preview(['itemId' => 0, 'title' => 'Proof New Product', 'alias' => '', 'itemType' => 'item', 'language' => $tag, 'category' => $under, 'categories' => [$under]]),
                $preview(['itemId' => 0, 'title' => 'Proof New Category', 'alias' => '', 'itemType' => 'category', 'language' => $tag, 'category' => $under]),
                $preview(['itemId' => 0, 'title' => '', 'alias' => '', 'itemType' => 'item', 'language' => $tag, 'category' => $under, 'categories' => [$under]]),
                $preview(['itemId' => 0, 'title' => '', 'alias' => '', 'itemType' => 'category', 'language' => $tag, 'category' => $under]),
            ];
            $want[$code] = [
                $below($page, MultilingualHelper::aliasOf(text: 'Proof New Product', langCode: $tag)),
                $below($page, MultilingualHelper::aliasOf(text: 'Proof New Category', langCode: $tag)),
                $page,
                $page,
            ];
        }

        $check('SA4 ★ a new product and a new category below the page of the category the form gives (' . $under . '), and with no name yet that page', $shown, $want);
    } else {
        $skip('SA4 a record not saved yet', $noMenu);
    }

    // ── SA5 ───────────────────────────────────────────────────────────────────
    echo "SA5 a site of one language\n";

    if ($product !== null) {
        Multilanguage::$enabled = false;
        $code = (string) array_key_first($product['tabs']);
        $shown = $preview([
            'itemId' => $product['id'], 'title' => $product['tabs'][$code]['name'], 'alias' => $product['tabs'][$code]['alias'],
            'itemType' => 'item', 'language' => $tagOf($code), 'category' => $product['main'], 'categories' => $product['categories'],
        ]);
        $check(
            'SA5 ★ the language filter off: the address names no language, the router\'s link to the page',
            $shown,
            Route::link(
                client: 'site',
                url: 'index.php?option=com_alfa&view=item&id=' . $product['id'] . ':' . $product['tabs'][$code]['alias'] . '&category_id=' . $product['through'],
                xhtml: false,
                absolute: true,
            ),
        );
        Multilanguage::$enabled = $keptFilter;
    } else {
        $skip('SA5 a site of one language', $noProduct);
    }

    // ── SA6 ───────────────────────────────────────────────────────────────────
    echo "SA6 the form's categories reach the preview\n";
    $root = JPATH_ADMINISTRATOR . '/components/com_alfa/';
    $itemForm = (string) file_get_contents($root . 'tmpl/item/edit.php');
    $categoryForm = (string) file_get_contents($root . 'tmpl/category/edit.php');
    $tabs = (string) file_get_contents($root . 'layouts/seo/multilingual.php');
    $layout = (string) file_get_contents($root . 'layouts/seo/preview.php');
    $controllerSource = (string) file_get_contents($root . 'src/Controller/SeoController.php');
    $script = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/js/admin/seo.js');
    $check(
        'SA6 ★ the forms give the layout their categories, the layout names the fields, the script sends them and follows their change, the controller reads them',
        [
            str_contains($itemForm, "'category'                => (int) \$this->form->getValue('id_category_default'),"),
            str_contains($itemForm, "'categories'              => (array) \$this->form->getValue('categories'),"),
            str_contains($categoryForm, "'category'                => (int) \$this->form->getValue('parent_id'),"),
            str_contains($tabs, "['category' => '#jform_parent_id']"),
            str_contains($tabs, "['category' => '#jform_id_category_default', 'categories' => '#jform_categories']"),
            str_contains($tabs, 'category:          $category,') && str_contains($tabs, 'categories:        $categories,'),
            str_contains($script, 'category: fieldSelectors.category ? document.querySelector(fieldSelectors.category) : null,'),
            str_contains($script, "field.addEventListener('change', () => this.handleBlur());"),
            str_contains($script, "category: this.fields.category ? this.fields.category.value : '',"),
            str_contains($script, "Array.from(this.fields.categories.selectedOptions, option => option.value).join(',')"),
            str_contains($controllerSource, "RequestScalar::int(\$input, 'category')"),
            str_contains($controllerSource, "RequestScalar::string(\$input, 'categories')"),
        ],
        array_fill(0, 12, true),
    );
    $check(
        'SA6 ★ nothing swaps a saved alias in the address: no saved alias is sent or kept, no text replaced, no catid',
        [
            str_contains($script, 'defaultAlias'),
            str_contains($tabs, 'defaultAlias'),
            str_contains($layout, 'defaultAlias') || str_contains($layout, 'realUrl'),
            str_contains($controllerSource, 'defaultAlias') || str_contains($controllerSource, 'realUrl'),
            str_contains($controllerSource, 'catid'),
            str_contains($controllerSource, "str_replace('/'"),
        ],
        array_fill(0, 6, false),
    );
} catch (\Throwable $e) {
    $check('the arms ran to their end', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no error');
} finally {
    Multilanguage::$enabled = $keptFilter;
}

echo "\nseo address: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
