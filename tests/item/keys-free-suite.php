<?php

/**
 * A FIELD'S KEY AND A SECTION'S KEY ARE FREE LABELS: THE SHOP CHANGES THEM AT ANY TIME, NOTHING NAMES A RECORD BY ONE.
 *
 * A text names a field by its number ({afield 3}), a link and a template name a page section by its number
 * (#section-12) and a field's template file by its number (item/field/3.php). So the key of a field (field_name) and of
 * a section (section_key) is a label: the forms offer it on a saved record as on a new one, a save that sends another
 * key keeps it, and nothing searches or rewrites a text or a file when it changes. A key stays unique: one another
 * record holds is given -2, -3. Every arm saves through the models, as the edit screens and the REST API do.
 *
 *   [KF1] ★ a new item field takes the key typed for it, else one made from its name; its form offers the key.
 *   [KF2] ★ once saved, the field's form still offers the key, the type stays read only, and the key's description
 *         says in plain words that it is a label and the field is named by its number, with an example.
 *   [KF3] ★ a save of the saved field that sends another key saves it; one that sends no key at all keeps the stored
 *         key; one that sends an empty key makes it from the name; another field's key is given -2.
 *   [KF4] ★ a page section: its form offers the key once saved; a save that sends another key saves it; one that sends
 *         none keeps the stored key, whatever the title becomes; another section's key is given -2 and the save says so.
 *   [KF5] the descriptions are drawn in words, and the refusals of a changed key are gone from the language.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: one category, the item fields and the page sections this run saves; all written inside the fixture
 * transaction and rolled back. The language tables of the page sections are made before it opens (a table made inside
 * it would commit it). Nothing survives the run and no shop stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/keys-free-suite.php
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
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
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

// The item field form renders its fields here as an administrator page draws them, asking the application for its
// template; a suite runs from the site docroot, where the administrator's template is not among the installed
// templates, so an installed one is pinned, as the suites that already draw the administrator's layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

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

echo "A field's key and a section's key are free labels\n", str_repeat('=', 70), "\n";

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

// The language tables first: a table made inside the fixture transaction would commit it.
MultilingualHelper::ensureLangSchema(tableName: PageSectionRecords::TABLE, primaryColumnName: PageSectionRecords::LANG_PK, fields: PageSectionRecords::TEXTS);
MultilingualHelper::ensureLangSchema(tableName: '#__alfa_item_fields', primaryColumnName: 'id_item_field', fields: ['name', 'description']);

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'KF' . $run);
$default = MultilingualHelper::getDefaultLanguageTag();
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$fx->begin();

/** Save a record through its model, as its screen does: whether it saved, the id, the error and what it said. */
$save = static function (string $model, string $name, array $data) use ($factory, $app): array {
    $writer = $factory->createModel($model, 'Administrator', ['ignore_request' => true]);
    $queued = \count($app->getMessageQueue());
    $saved = $writer->save($data);
    $said = array_column(\array_slice($app->getMessageQueue(true), $queued), 'message');

    return [
        'saved' => (bool) $saved,
        'id' => $saved ? ((int) ($data['id'] ?? 0) ?: (int) $writer->getState($name . '.id')) : 0,
        'error' => $saved ? '' : (string) $writer->getError(),
        'said' => $said,
    ];
};

/** A record's form, as its edit screen loads it for the record (0 for a new one). */
$formOf = static function (string $model, string $name, int $id) use ($factory): ?Form {
    $reader = $factory->createModel($model, 'Administrator', ['ignore_request' => true]);
    $reader->setState($name . '.id', $id);
    $form = $reader->getForm([], false);

    return $form instanceof Form ? $form : null;
};

/** One column of a row, as stored. */
$stored = static fn (string $table, string $column, int $id): string => (string) $db->setQuery(
    'SELECT ' . $db->quoteName($column) . ' FROM ' . $db->quoteName($table) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id,
)->loadResult();

try {
    $category = $fx->category(state: 1);

    /** An item field's data as its form posts it, scoped to the fixture category. */
    $field = static fn (array $over): array => $over + [
        'id' => 0,
        'type' => 'choice',
        'state' => 1,
        'informational' => 1,
        'required' => 0,
        'filterable' => 0,
        'searchable' => 0,
        'name_' . $default => 'Key free ' . $run,
        'field_name' => '',
        'categories' => [$category],
        'values' => [],
        'deleted_value_ids' => '',
    ];

    // [KF1] A new field's key.
    $typed = $save('Itemfield', 'itemfield', $field(['field_name' => 'kf-typed-' . $run]));
    $made = $save('Itemfield', 'itemfield', $field(['name_' . $default => 'Key Free Made ' . $run]));
    check('[KF1] fixture: both fields were saved', [$typed['saved'], $typed['error'], $made['saved'], $made['error']], [true, '', true, '']);
    check(
        '[KF1] ★ a new field takes the key typed for it, else one made from its name',
        [$stored('#__alfa_item_fields', 'field_name', $typed['id']), $stored('#__alfa_item_fields', 'field_name', $made['id'])],
        ['kf-typed-' . $run, 'key-free-made-' . $run],
    );

    $newForm = $formOf('Itemfield', 'itemfield', 0);
    check('[KF1] ★ the form of a new field offers its key', $newForm === null ? null : [(string) $newForm->getFieldAttribute('field_name', 'readonly', ''), (string) $newForm->getFieldAttribute('type', 'readonly', '')], ['', '']);

    // [KF2] The saved field's form.
    $savedForm = $formOf('Itemfield', 'itemfield', $typed['id']);
    check(
        '[KF2] ★ once saved, the form still offers the key; the type stays read only',
        $savedForm === null ? null : [(string) $savedForm->getFieldAttribute('field_name', 'readonly', ''), (string) $savedForm->getFieldAttribute('type', 'readonly', '')],
        ['', 'true'],
    );

    $description = Text::_('COM_ALFA_FORM_DESC_ITEMFIELD_FIELD_NAME');
    check(
        '[KF2] ★ its description says the key is a label and the field is named by its number, with an example',
        [str_contains($description, '{afield 3}'), str_contains($description, 'label'), str_contains($description, 'set once')],
        [true, true, false],
    );

    // [KF3] Saves of the saved field.
    $changed = $save('Itemfield', 'itemfield', $field(['id' => $typed['id'], 'field_name' => 'kf-other-' . $run, 'name_' . $default => 'Renamed ' . $run]));
    check(
        '[KF3] ★ a save that sends another key saves it, with the rest of the save',
        [$changed['saved'], $changed['error'], $stored('#__alfa_item_fields', 'field_name', $typed['id']), MultilingualHelper::getTranslatedValue(id: $typed['id'], tableName: '#__alfa_item_fields', primaryColumnName: 'id_item_field', field: 'name', langTag: $default)],
        [true, '', 'kf-other-' . $run, 'Renamed ' . $run],
    );

    $withoutKey = $field(['id' => $typed['id'], 'name_' . $default => 'Kept by none ' . $run]);
    unset($withoutKey['field_name']);
    $none = $save('Itemfield', 'itemfield', $withoutKey);
    check('[KF3] ★ a save that sends no key at all keeps the stored one', [$none['saved'], $stored('#__alfa_item_fields', 'field_name', $typed['id'])], [true, 'kf-other-' . $run]);

    $emptied = $save('Itemfield', 'itemfield', $field(['id' => $typed['id'], 'field_name' => '', 'name_' . $default => 'From Name ' . $run]));
    $taken = $save('Itemfield', 'itemfield', $field(['id' => $made['id'], 'field_name' => 'from-name-' . $run]));
    check(
        '[KF3] ★ an empty key is made from the name; another field\'s key is given -2',
        [$emptied['saved'], $stored('#__alfa_item_fields', 'field_name', $typed['id']), $taken['saved'], $stored('#__alfa_item_fields', 'field_name', $made['id'])],
        [true, 'from-name-' . $run, true, 'from-name-' . $run . '-2'],
    );

    // [KF4] A page section.
    $section = static fn (array $over): array => $over + [
        'id' => 0,
        'state' => 1,
        'categories' => [],
        'title_' . $default => 'Key free section ' . $run,
        'body_' . $default => '<p>Kept.</p>',
    ];

    $first = $save('Pagesection', 'pagesection', $section([]));
    $sectionKey = $first['saved'] ? $stored(PageSectionRecords::TABLE, 'section_key', $first['id']) : '';
    check('[KF4] fixture: the section was saved, its key made from its title', [$first['saved'], $first['error'], $sectionKey], [true, '', 'key-free-section-' . $run]);

    $savedSectionForm = $formOf('Pagesection', 'pagesection', $first['id']);
    check(
        '[KF4] ★ a saved section\'s form offers the key',
        $savedSectionForm === null ? null : (string) $savedSectionForm->getFieldAttribute('section_key', 'readonly', ''),
        '',
    );

    $rekeyed = $save('Pagesection', 'pagesection', $section(['id' => $first['id'], 'section_key' => 'moved-' . $run, 'title_' . $default => 'Moved ' . $run]));
    check('[KF4] ★ a save that sends another key saves it', [$rekeyed['saved'], $rekeyed['error'], $stored(PageSectionRecords::TABLE, 'section_key', $first['id'])], [true, '', 'moved-' . $run]);

    $sectionNone = $save('Pagesection', 'pagesection', $section(['id' => $first['id'], 'title_' . $default => 'Retitled ' . $run]));
    check('[KF4] ★ a save that sends no key keeps the stored one, whatever the title becomes', [$sectionNone['saved'], $stored(PageSectionRecords::TABLE, 'section_key', $first['id'])], [true, 'moved-' . $run]);

    $second = $save('Pagesection', 'pagesection', $section(['section_key' => 'moved-' . $run, 'title_' . $default => 'Second ' . $run]));
    check(
        '[KF4] ★ another section\'s key is given -2, and the save says so',
        [$second['saved'], $stored(PageSectionRecords::TABLE, 'section_key', $second['id']), \count(array_filter($second['said'], static fn (string $message): bool => str_contains($message, 'moved-' . $run . '-2')))],
        [true, 'moved-' . $run . '-2', 1],
    );

    // [KF5] The descriptions in words.
    $sectionDescription = Text::_('COM_ALFA_FORM_DESC_PAGESECTION_KEY');
    check(
        '[KF5] both descriptions are drawn in words, the section\'s names the link by number; the refusals of a changed key are gone',
        [
            $description !== 'COM_ALFA_FORM_DESC_ITEMFIELD_FIELD_NAME',
            $sectionDescription !== 'COM_ALFA_FORM_DESC_PAGESECTION_KEY',
            str_contains($sectionDescription, '#section-12'),
            Text::_('COM_ALFA_ITEMFIELD_KEY_KEPT'),
            Text::_('COM_ALFA_PAGESECTION_KEY_KEPT'),
        ],
        [true, true, true, 'COM_ALFA_ITEMFIELD_KEY_KEPT', 'COM_ALFA_PAGESECTION_KEY_KEPT'],
    );
} finally {
    $fx->rollback();
    PageSectionRecords::forget();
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

echo "\nkeys free: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
