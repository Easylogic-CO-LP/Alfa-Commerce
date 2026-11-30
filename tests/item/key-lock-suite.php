<?php

/**
 * A FIELD'S KEY AND A SECTION'S KEY ARE SET ONCE: WRITTEN WHILE THE RECORD IS NEW, READ ONLY FROM ITS FIRST SAVE ON.
 *
 * A text's {alfafield key} token names an item field by its key (field_name), and the product page's link to a page
 * section (#section-key) and a template override name the section by its key (section_key). ItemfieldModel and
 * PagesectionModel keep the key a record was first saved with: their forms show it read only once the record has an
 * id, and a save that sends another key is refused before anything is written, so a token or a link never breaks.
 * Every arm saves through the models, as the edit screens and the REST API do.
 *
 *   [KL1] ★ a new item field takes the key typed for it, else one made from its name; its form offers the key while
 *         the field is new.
 *   [KL2] ★ once saved, the field's form shows the key read only, as it shows the type, and describes it in plain
 *         words: set once, the token that names it, an example.
 *   [KL3] ★ a save of the saved field that sends another key is refused, saying which key stays, and nothing of it is
 *         written; a save that sends no key, the same key, or the same in other letter case keeps the key.
 *   [KL4] ★ a page section: its form offers the key while it is new and shows it read only once saved; a save that
 *         sends another key is refused and writes nothing; one that sends none or the same keeps it, and says nothing
 *         of a key given to another section.
 *   [KL5] the descriptions of both keys are drawn in words, not as their language keys.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: one category, the item fields and the page sections this run saves; all written inside the fixture
 * transaction and rolled back. The language tables of the page sections are made before it opens (a table made inside
 * it would commit it). Nothing survives the run and no shop stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/key-lock-suite.php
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

echo "A field's key and a section's key are set once\n", str_repeat('=', 70), "\n";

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
$fx = new InventoryFixtures(db: $db, token: 'KL' . $run);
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
        'name_' . $default => 'Key lock ' . $run,
        'field_name' => '',
        'categories' => [$category],
        'values' => [],
        'deleted_value_ids' => '',
    ];

    // [KL1] A new field's key.
    $typed = $save('Itemfield', 'itemfield', $field(['field_name' => 'kl-typed-' . $run]));
    $made = $save('Itemfield', 'itemfield', $field(['name_' . $default => 'Key Lock Made ' . $run]));
    check('[KL1] fixture: both fields were saved', [$typed['saved'], $typed['error'], $made['saved'], $made['error']], [true, '', true, '']);
    check(
        '[KL1] ★ a new field takes the key typed for it, else one made from its name',
        [$stored('#__alfa_item_fields', 'field_name', $typed['id']), $stored('#__alfa_item_fields', 'field_name', $made['id'])],
        ['kl-typed-' . $run, 'key-lock-made-' . $run],
    );

    $newForm = $formOf('Itemfield', 'itemfield', 0);
    check('[KL1] ★ the form of a new field offers its key', $newForm === null ? null : [(string) $newForm->getFieldAttribute('field_name', 'readonly', ''), (string) $newForm->getFieldAttribute('type', 'readonly', '')], ['', '']);

    // [KL2] The saved field's form.
    $savedForm = $formOf('Itemfield', 'itemfield', $typed['id']);
    check(
        '[KL2] ★ once saved, the form shows the key read only, as it shows the type',
        $savedForm === null ? null : [(string) $savedForm->getFieldAttribute('field_name', 'readonly', ''), (string) $savedForm->getFieldAttribute('type', 'readonly', '')],
        ['true', 'true'],
    );
    $keyHtml = '';

    if ($savedForm !== null) {
        $savedForm->setValue('field_name', null, 'kl-typed-' . $run);
        $keyHtml = $savedForm->renderField('field_name');
    }

    check('[KL2] ★ and the key is drawn as a read-only box holding the stored key', [str_contains($keyHtml, 'readonly'), str_contains($keyHtml, 'kl-typed-' . $run)], [true, true]);

    $description = Text::_('COM_ALFA_FORM_DESC_ITEMFIELD_FIELD_NAME');
    check(
        '[KL2] ★ its description says in plain words that it is set once, names the token and gives an example',
        [
            $savedForm === null ? null : $savedForm->getFieldAttribute('field_name', 'description'),
            str_contains($description, '{alfafield colour}'),
            str_contains($description, 'set once'),
        ],
        ['COM_ALFA_FORM_DESC_ITEMFIELD_FIELD_NAME', true, true],
    );

    // [KL3] Saves of the saved field.
    $kept = 'kl-typed-' . $run;
    $other = $save('Itemfield', 'itemfield', $field(['id' => $typed['id'], 'field_name' => 'kl-other-' . $run, 'name_' . $default => 'Renamed ' . $run]));
    check('[KL3] ★ a save that sends another key is refused, saying which key stays', [$other['saved'], str_contains($other['error'], $kept)], [false, true]);
    check(
        '[KL3] ★ and nothing of it is written: the key and the name stay',
        [$stored('#__alfa_item_fields', 'field_name', $typed['id']), MultilingualHelper::getTranslatedValue(id: $typed['id'], tableName: '#__alfa_item_fields', primaryColumnName: 'id_item_field', field: 'name', langTag: $default)],
        [$kept, 'Key lock ' . $run],
    );

    $none = $save('Itemfield', 'itemfield', $field(['id' => $typed['id'], 'field_name' => '', 'name_' . $default => 'Kept by none ' . $run]));
    $same = $save('Itemfield', 'itemfield', $field(['id' => $typed['id'], 'field_name' => $kept]));
    $upper = $save('Itemfield', 'itemfield', $field(['id' => $typed['id'], 'field_name' => strtoupper($kept)]));
    check(
        '[KL3] ★ a save that sends no key, the same key, or the same in capitals saves and keeps the key',
        [$none['saved'], $same['saved'], $upper['saved'], $stored('#__alfa_item_fields', 'field_name', $typed['id'])],
        [true, true, true, $kept],
    );

    // [KL4] A page section.
    $section = static fn (array $over): array => $over + [
        'id' => 0,
        'type' => 'text',
        'state' => 1,
        'categories' => [],
        'title_' . $default => 'Key lock section ' . $run,
        'body_' . $default => '<p>Kept.</p>',
    ];

    $first = $save('Pagesection', 'pagesection', $section([]));
    $sectionKey = $first['saved'] ? $stored(PageSectionRecords::TABLE, 'section_key', $first['id']) : '';
    check('[KL4] fixture: the section was saved, its key made from its title', [$first['saved'], $first['error'], $sectionKey], [true, '', 'key-lock-section-' . $run]);

    $newSectionForm = $formOf('Pagesection', 'pagesection', 0);
    $savedSectionForm = $formOf('Pagesection', 'pagesection', $first['id']);
    check(
        '[KL4] ★ a new section\'s form offers the key; once saved it is read only',
        [
            $newSectionForm === null ? null : (string) $newSectionForm->getFieldAttribute('section_key', 'readonly', ''),
            $savedSectionForm === null ? null : (string) $savedSectionForm->getFieldAttribute('section_key', 'readonly', ''),
        ],
        ['', 'true'],
    );

    $rekeyed = $save('Pagesection', 'pagesection', $section(['id' => $first['id'], 'section_key' => 'moved-' . $run, 'title_' . $default => 'Moved ' . $run]));
    check('[KL4] ★ a save that sends another key is refused, saying which key stays', [$rekeyed['saved'], str_contains($rekeyed['error'], $sectionKey)], [false, true]);
    check(
        '[KL4] ★ and nothing of it is written',
        [$stored(PageSectionRecords::TABLE, 'section_key', $first['id']), MultilingualHelper::getTranslatedValue(id: $first['id'], tableName: PageSectionRecords::TABLE, primaryColumnName: PageSectionRecords::LANG_PK, field: 'title', langTag: $default)],
        [$sectionKey, 'Key lock section ' . $run],
    );

    $sectionNone = $save('Pagesection', 'pagesection', $section(['id' => $first['id'], 'title_' . $default => 'Retitled ' . $run]));
    $sectionSame = $save('Pagesection', 'pagesection', $section(['id' => $first['id'], 'section_key' => $sectionKey]));
    check(
        '[KL4] ★ a save that sends no key, or the same, keeps it, whatever the title becomes',
        [$sectionNone['saved'], $sectionSame['saved'], $stored(PageSectionRecords::TABLE, 'section_key', $first['id'])],
        [true, true, $sectionKey],
    );
    check(
        '[KL4] and says nothing of a key given to another section',
        \count(array_filter(array_merge($sectionNone['said'], $sectionSame['said']), static fn (string $message): bool => str_contains($message, $sectionKey))),
        0,
    );

    // [KL5] The descriptions in words.
    $sectionDescription = Text::_('COM_ALFA_FORM_DESC_PAGESECTION_KEY');
    check(
        '[KL5] both descriptions are drawn in words, and the section\'s says the key is set once',
        [
            $description !== 'COM_ALFA_FORM_DESC_ITEMFIELD_FIELD_NAME',
            $sectionDescription !== 'COM_ALFA_FORM_DESC_PAGESECTION_KEY',
            str_contains($sectionDescription, 'set once'),
            Text::_('COM_ALFA_ITEMFIELD_KEY_KEPT') !== 'COM_ALFA_ITEMFIELD_KEY_KEPT',
            Text::_('COM_ALFA_PAGESECTION_KEY_KEPT') !== 'COM_ALFA_PAGESECTION_KEY_KEPT',
        ],
        [true, true, true, true, true],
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

echo "\nkeys set once: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
