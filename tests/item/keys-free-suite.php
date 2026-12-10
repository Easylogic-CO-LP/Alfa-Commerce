<?php

/**
 * AN ITEM FIELD HAS NO KEY AND A SECTION'S KEY IS A FREE LABEL: NOTHING NAMES A RECORD BY A KEY.
 *
 * A text names a field by its number ({afield 3}), a visibility rule by its number (3.value), the REST API by its id
 * ({"field": 3, "code": "silver"}), a template by its number (item/field/3.php, ItemFieldsHelper::find($item, 3)); a
 * link names a page section by its number (#section-12). So an item field carries no key at all, and a section's key
 * (section_key) is a label: the form offers it on a saved section as on a new one, a save that sends another key keeps
 * it, and nothing searches or rewrites a text or a file when it changes. A section's key stays unique: one another
 * section holds is given -2, -3. Every save goes through the models, as the edit screens and the REST API do.
 *
 *   [KF1] ★ an item field has no key: its table has no field_name column, its form offers none, its list neither
 *         sorts nor searches by one.
 *   [KF2] ★ a new field is saved with its name alone, and named by its number; a save that still sends a key (an
 *         older REST client) is saved, the key ignored.
 *   [KF3] ★ the update: a checkout field's visibility rule that names a field by its key (kf_type.value) names it by
 *         its number, a key made only of digits too; the checkout's invoice_differs and the key of no field stay; an
 *         item field's rule, by number already, stays as it is. Each family is carried once and says so in
 *         #__alfa_meta (showon.by_number.<table>), so a second run reads no rule again. The step writes its line to the
 *         maintenance log, as the update does; the rows it reads and changes and the facts it writes are this
 *         process's own copies (harness ProcessSeam), the shop's rules and facts among them, never the shop's tables.
 *   [KF4] ★ a page section: its form offers the key once saved; a save that sends another key saves it; one that sends
 *         none keeps the stored key, whatever the title becomes; another section's key is given -2 and the save says so.
 *   [KF5] the section's key is described in words, as a name to find the section by in its list and no link (the
 *         product page does not use it, the owner's ruling of G43); the words of an item field's key are gone.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables); no row of the shop's changed
 *         (ProcessSeam::untouched()).
 *
 * Fixtures: one category, the item fields, the checkout fields and the page sections this run writes; all in this
 * process's copies, the work sealed (InventoryFixtures, ProcessSeam::seal()): a statement that would reach a table no
 * copy holds is refused and named. The language tables of the page sections are made before the seal, which refuses a
 * table made under it. The tables whose visibility rules the update's step rewrites (the checkout fields, the item
 * fields, their product and variant overrides) and the runner's own rows, where it keeps its facts, are this process's
 * copies from before the fixtures, so the run's checkout and item fields are written there. Nothing survives the run
 * and no shop stock is read or moved.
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
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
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
$oracle = BackgroundTables::second();

// An identity, as an administrator page has one: a Super User of the run's own.
$runSuperUser = OwnShop::superUser($db, 'keys-free');
$app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($runSuperUser));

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

echo "An item field has no key, a section's key is a free label\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The language tables first, before the seal: it refuses a table made under it.
MultilingualHelper::ensureLangSchema(tableName: PageSectionRecords::TABLE, primaryColumnName: PageSectionRecords::LANG_PK, fields: PageSectionRecords::TEXTS);
MultilingualHelper::ensureLangSchema(tableName: '#__alfa_item_fields', primaryColumnName: 'id_item_field', fields: ['name', 'description']);

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'KF' . $run, superUserId: $runSuperUser);
$default = MultilingualHelper::getDefaultLanguageTag();
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
// The tables the update's step reads and rewrites, and its facts (the runner's own rows), this process's copies: it
// rewrites every rule it finds, the shop's among them, and it does so there alone.
ProcessSeam::engage($db, 'alfa_form_fields', 'alfa_item_fields', 'alfa_item_field_overrides', 'alfa_item_combination_field_params');
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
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
        'categories' => [$category],
        'values' => [],
    ];

    // [KF1] No key anywhere.
    $columns = array_map('strval', $db->setQuery(
        'SELECT ' . $db->quoteName('COLUMN_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
        . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE() AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($p . 'alfa_item_fields'),
    )->loadColumn() ?: []);
    $newForm = $formOf('Itemfield', 'itemfield', 0);
    $list = $factory->createModel('Itemfields', 'Administrator', ['ignore_request' => true]);
    check(
        '[KF1] ★ the table has no field_name, the form offers no key, the list neither sorts nor searches by one',
        [
            \in_array('field_name', $columns, true),
            $newForm === null ? null : $newForm->getField('field_name'),
            \in_array('a.field_name', (array) (new \ReflectionProperty($list, 'filter_fields'))->getValue($list), true),
        ],
        [false, false, false],
    );

    // [KF2] A field saved with its name alone, and one sent with a key.
    $plain = $save('Itemfield', 'itemfield', $field(['name_' . $default => 'Key free plain ' . $run]));
    $keyed = $save('Itemfield', 'itemfield', $field(['name_' . $default => 'Key free sent ' . $run, 'field_name' => 'kf-sent-' . $run]));
    check(
        '[KF2] ★ a new field is saved with its name alone; one sent with a key is saved too, the key ignored',
        [
            $plain['saved'], $plain['error'], $plain['id'] > 0,
            $keyed['saved'], $keyed['error'], $keyed['id'] > 0,
            MultilingualHelper::getTranslatedValue(id: $plain['id'], tableName: '#__alfa_item_fields', primaryColumnName: 'id_item_field', field: 'name', langTag: $default),
        ],
        [true, '', true, true, '', true, 'Key free plain ' . $run],
    );

    // [KF3] The update's rewrite of the visibility rules, on rows of this run.
    $insertCheckout = static function (string $key, array $rule = []) use ($db): int {
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__alfa_form_fields') . ' (' . implode(', ', $db->quoteName(['type', 'params', 'field_name', 'created_by', 'state'])) . ')'
            . ' VALUES (' . $db->quote('text') . ', ' . $db->quote((string) json_encode($rule === [] ? [] : ['showon' => json_encode($rule)])) . ', ' . $db->quote($key) . ', 0, 0)',
        )->execute();

        return (int) $db->insertid();
    };
    $leaf = static fn (string $operand, string $value): array => ['operand' => $operand, 'operator' => '=', 'value' => $value];
    $typeId = $insertCheckout('kf_type_' . $run);
    // A key made only of digits, as a field named with digits was keyed: never a number of the 9 digits' size here.
    $digitsKey = (string) random_int(100000000, 999999999);
    $digitsId = $insertCheckout($digitsKey);
    $companyId = $insertCheckout('kf_company_' . $run, ['match' => 'all', 'action' => 'show', 'rules' => [
        $leaf('kf_type_' . $run . '.value', 'business'),
        ['match' => 'any', 'rules' => [$leaf('invoice_differs.value', '1'), $leaf('kf_gone_' . $run . '.value', 'x')]],
        $leaf($digitsKey . '.value', 'y'),
    ]]);
    $itemRule = ['match' => 'all', 'action' => 'show', 'rules' => [$leaf($plain['id'] . '.value', '1')]];
    $gated = $save('Itemfield', 'itemfield', $field(['name_' . $default => 'Key free gated ' . $run, 'showon' => (string) json_encode($itemRule)]));
    $operands = static function (string $table, int $id) use ($stored): array {
        $params = json_decode($stored($table, 'params', $id), true);
        $rule = json_decode((string) ($params['showon'] ?? ''), true);
        $out = [];

        if (!\is_array($rule)) {
            return $out;
        }

        array_walk_recursive($rule, static function ($value, $key) use (&$out): void {
            if ($key === 'operand') {
                $out[] = $value;
            }
        });

        return $out;
    };

    if (!class_exists('com_alfaInstallerScript', false)) {
        require_once JPATH_ADMINISTRATOR . '/components/com_alfa/script.php';
    }

    // A shop the update has not carried yet: the facts of the carried families go, in the copy of the runner's rows.
    $carried = static fn (): array => array_map('strval', $db->setQuery(
        'SELECT ' . $db->quoteName('name') . ' FROM ' . $db->quoteName('#__alfa_meta')
        . ' WHERE ' . $db->quoteName('name') . ' LIKE ' . $db->quote('showon.by\\_number.%') . ' ORDER BY ' . $db->quoteName('name'),
    )->loadColumn() ?: []);
    $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_meta') . ' WHERE ' . $db->quoteName('name') . ' LIKE ' . $db->quote('showon.by\\_number.%'))->execute();
    $script = new \com_alfaInstallerScript();
    $rewrite = new \ReflectionMethod($script, 'showonRulesByNumber');
    $unmoved = $rewrite->invoke($script);
    $first = [$operands('#__alfa_form_fields', $companyId), $operands('#__alfa_item_fields', $gated['id'])];
    $factsFirst = $carried();
    // A checkout field named as a rewritten number reads as a key no more once its family is carried.
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_form_fields') . ' SET ' . $db->quoteName('field_name') . ' = ' . $db->quote((string) $typeId)
        . ' WHERE ' . $db->quoteName('id') . ' = ' . $digitsId,
    )->execute();
    $again = $rewrite->invoke($script);
    check('[KF3] fixture: the item field with a rule was saved', [$gated['saved'], $gated['error']], [true, '']);
    check(
        '[KF3] ★ the checkout rule names the fields by number, the one keyed with digits too; invoice_differs and the key of no field stay; the item field\'s rule stays',
        [$unmoved, $first],
        [[], [[$typeId . '.value', 'invoice_differs.value', 'kf_gone_' . $run . '.value', $digitsId . '.value'], [$plain['id'] . '.value']]],
    );
    check(
        '[KF3] ★ each family says it is carried',
        $factsFirst,
        ['showon.by_number.alfa_form_fields', 'showon.by_number.alfa_item_fields'],
    );
    check(
        '[KF3] ★ a second run reads no rule again, though a field is now named as a number the rules hold',
        [$again, [$operands('#__alfa_form_fields', $companyId), $operands('#__alfa_item_fields', $gated['id'])]],
        [[], $first],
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
        '[KF5] the section\'s key is described in words, naming no link; the words of an item field\'s key are gone',
        [
            $sectionDescription !== 'COM_ALFA_FORM_DESC_PAGESECTION_KEY',
            !str_contains($sectionDescription, '#section-'),
            Text::_('COM_ALFA_FORM_DESC_ITEMFIELD_FIELD_NAME'),
            Text::_('COM_ALFA_ITEMFIELDS_FIELD_NAME'),
            Text::_('COM_ALFA_ITEMFIELD_NAME_REQUIRED'),
            Text::_('COM_ALFA_ITEMFIELD_KEY_KEPT'),
            Text::_('COM_ALFA_PAGESECTION_KEY_KEPT'),
        ],
        [
            true, true, 'COM_ALFA_FORM_DESC_ITEMFIELD_FIELD_NAME', 'COM_ALFA_ITEMFIELDS_FIELD_NAME', 'COM_ALFA_ITEMFIELD_NAME_REQUIRED',
            'COM_ALFA_ITEMFIELD_KEY_KEPT', 'COM_ALFA_PAGESECTION_KEY_KEPT',
        ],
    );
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }

    PageSectionRecords::forget();
}

check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[T1] no shop row was changed: the rules\' tables and the facts were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nkeys free: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
