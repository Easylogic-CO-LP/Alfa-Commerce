<?php

/**
 * PICKER STATES PROTOTYPE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$installSql = $installed ? $component . '/sql/install.mysql.utf8.sql' : $component . '/administrator/sql/install.mysql.utf8.sql';
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';
$siteLanguage = $installed ? $docroot . '/language/en-GB/com_alfa.ini' : $component . '/site/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

$settings = ['secret' => 'picker-states-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'session_metadata' => false];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=item&layout=edit&id=1';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
require \dirname(__DIR__) . '/harness/IsolatedRun.php';

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zpicker', settings: $settings);
$db = $run->db;
$container = \Joomla\CMS\Factory::getContainer();
$run->componentTables(installSql: $installSql);
$own = $run->options;

foreach ([
    'CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `package_id` INTEGER, `name` VARCHAR(100), `type` VARCHAR(20), `element` VARCHAR(100), `changelogurl` TEXT, `folder` VARCHAR(100), `client_id` INTEGER, `enabled` INTEGER, `access` INTEGER, `protected` INTEGER, `locked` INTEGER, `manifest_cache` TEXT, `params` TEXT, `custom_data` TEXT, `checked_out` INTEGER, `checked_out_time` DATETIME, `ordering` INTEGER, `state` INTEGER, `note` VARCHAR(255))' . $own,
    'CREATE TABLE `#__usergroups` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `title` VARCHAR(100))' . $own,
    'CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` VARCHAR(100), `ordering` INTEGER, `rules` VARCHAR(5120))' . $own,
    'CREATE TABLE `#__user_usergroup_map` (`user_id` INTEGER, `group_id` INTEGER)' . $own,
    'CREATE TABLE `#__users` (`id` INTEGER PRIMARY KEY, `name` VARCHAR(400), `username` VARCHAR(150), `email` VARCHAR(100), `block` INTEGER, `params` TEXT)' . $own,
    'CREATE TABLE `#__assets` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `level` INTEGER, `name` VARCHAR(50), `title` VARCHAR(100), `rules` VARCHAR(5120))' . $own,
    'INSERT INTO `#__assets` VALUES (1, 0, 0, 3, 0, \'root.1\', \'Root Asset\', \'{"core.admin":{"8":1}}\'), (2, 1, 1, 2, 1, \'com_alfa\', \'com_alfa\', \'{}\')',
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1)",
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 8, 'Public'), (9, 1, 2, 3, 'Guest'), (2, 1, 4, 5, 'Registered'), (8, 1, 6, 7, 'Super Users')",
    "INSERT INTO `#__users` VALUES (42, 'Staff', 'staff', 'staff@shop.example', 0, '{}')",
    'INSERT INTO `#__user_usergroup_map` VALUES (42, 8)',
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]'), (2, 'Registered', 2, '[2]'), (5, 'Guest', 1, '[9]')",
] as $statement) {
    $db->setQuery($statement)->execute();
}

$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;
$app->loadIdentity(new \Joomla\CMS\User\User(42));
$app->loadLanguage();
(new ReflectionMethod(\Joomla\CMS\Application\CMSApplication::class, 'loadLibraryLanguage'))->invoke($app);
$language = $app->getLanguage();
$readIni = static fn (string $file): array => array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($file, false, INI_SCANNER_RAW) ?: []);
$strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
$strings->setValue($language, $readIni($adminLanguage) + (is_file($siteLanguage) ? $readIni($siteLanguage) : []) + $strings->getValue($language));
$app->loadDocument();
(new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
    ->setValue($app, (object) ['template' => 'atum', 'params' => new \Joomla\Registry\Registry(), 'parent' => '', 'inheritable' => 0]);
$app->set('themeInherits', '');
(new ReflectionProperty(\Joomla\CMS\Component\ComponentHelper::class, 'components'))->setValue(null, [
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_media' => new \Joomla\CMS\Component\ComponentRecord(['id' => 2, 'option' => 'com_media', 'enabled' => 1, 'params' => '{"image_extensions":"jpg,png,webp","restrict_uploads_extensions":"jpg,png,webp"}']),
    'com_languages' => new \Joomla\CMS\Component\ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
]);

$schema = \Alfa\Component\Alfa\Administrator\Helper\SyncHelper::languageSchema();

foreach ($schema as $table => $definition) {
    \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::ensureLangSchema(tableName: $table, primaryColumnName: $definition['pk'], fields: $definition['fields']);
}


$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$app->set('offset', 'UTC');

// The reason a save stopped, as the component logs it: a refused save says why in the model's error, a save that
// stopped in its transaction only in the log.
$logged = [];
\Joomla\CMS\Log\Log::addLogger(['logger' => 'callback', 'callback' => static function (\Joomla\CMS\Log\LogEntry $entry) use (&$logged): void {
    if ($entry->priority <= \Joomla\CMS\Log\Log::ERROR) {
        $logged[] = $entry->message;
    }
}], \Joomla\CMS\Log\Log::ALL, ['com_alfa']);

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};
// An arm that stops counts as failed, with what stopped it, and the next arm runs.
$stopped = static function (string $arm, \Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$arm}] stopped: " . \get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

echo "One rule for every record picker of the product form\n" . str_repeat('=', 70) . "\n";

$now = \Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition::now();
$day = static fn (int $days): string => gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + $days * 86400);
$stamp = '2026-01-01 00:00:00';
$text = static fn (string $key): string => \Joomla\CMS\Language\Text::_($key);
// The words of each reason, as the language file says them.
$mark = static fn (string $reason): string => $text('COM_ALFA_PICKER_MARK_' . $reason);
$marked = static fn (string $name, string $reason): string => $name . ' (' . $mark($reason) . ')';

// THE RUN'S RECORDS, each with its number: the categories Shirts, Hats, Old shirts (archived once the products hold it),
// Bin (in the trash) and Draft (unpublished); the manufacturers Acme, Draft maker, Old maker (archived once held) and
// Bin maker; the labels Plain, Draft, Soon (before its start), Over (after its end), Old and Bin (archived and trashed
// once held); the page sections Delivery (every product), Care (Shirts), Sizing (Hats), Draft, Old (archived once held),
// Bin and Soon; the shipping methods Courier, Draft courier, Old courier (archived once held) and Bin courier.
$named = static function (string $table, string $langPk, int $id, array $row, array $texts) use ($db): void {
    $record = (object) (['id' => $id] + $row);
    $db->insertObject($table, $record);
    $words = (object) ([$langPk => $id] + $texts);
    $db->insertObject($table . '_en_gb', $words);
};

foreach ([[10, 'Shirts', 1], [11, 'Hats', 1], [12, 'Old shirts', 1], [13, 'Bin', -2], [14, 'Draft', 0]] as [$id, $name, $state]) {
    $named('#__alfa_categories', 'id_category', $id, ['parent_id' => 0, 'state' => $state, 'modified' => $stamp, 'meta_data' => '{}', 'layouts' => '{}', 'list_options' => '{}'], ['name' => $name, 'alias' => strtolower(str_replace(' ', '-', $name))]);
}

foreach ([[20, 'Acme', 1], [21, 'Draft maker', 0], [22, 'Old maker', 1], [23, 'Bin maker', -2]] as [$id, $name, $state]) {
    $named('#__alfa_manufacturers', 'id_manufacturer', $id, ['meta_data' => '{}', 'state' => $state, 'modified' => $stamp, 'ordering' => $id], ['name' => $name, 'alias' => strtolower(str_replace(' ', '-', $name))]);
}

foreach ([[30, 'Plain', 1, null, null], [31, 'Draft', 0, null, null], [32, 'Soon', 1, $day(10), null], [33, 'Over', 1, null, $day(-10)], [34, 'Old', 1, null, null], [35, 'Bin', 1, null, null]] as [$id, $name, $state, $up, $down]) {
    $named('#__alfa_labels', 'id_label', $id, ['state' => $state, 'publish_up' => $up, 'publish_down' => $down, 'modified' => $stamp, 'ordering' => $id], ['name' => $name]);
}

foreach ([[40, 'delivery', 'Delivery', 1, null, []], [41, 'care', 'Care', 1, null, [10]], [42, 'sizing', 'Sizing', 1, null, [11]], [43, 'draft', 'Draft', 0, null, []],
    [44, 'old', 'Old', 1, null, []], [45, 'bin', 'Bin', -2, null, []], [46, 'soon', 'Soon', 1, $day(10), []]] as [$id, $key, $title, $state, $up, $categories]) {
    $named('#__alfa_page_sections', 'id_page_section', $id, ['section_key' => $key, 'placement' => 'sections', 'state' => $state, 'publish_up' => $up, 'access' => 1, 'with_subcategories' => 1, 'modified' => $stamp, 'ordering' => $id], ['title' => $title, 'body' => '<p>The shop\'s ' . strtolower($title) . '.</p>']);

    foreach ($categories as $category) {
        $link = (object) ['page_section_id' => $id, 'category_id' => $category];
        $db->insertObject('#__alfa_page_section_categories', $link);
    }
}

foreach ([[50, 'Courier', 1], [51, 'Draft courier', 0], [52, 'Old courier', 1], [53, 'Bin courier', -2]] as [$id, $name, $state]) {
    $named('#__alfa_shipments', 'id_shipment', $id, ['type' => 'standard', 'params' => '{}', 'state' => $state, 'ordering' => $id], ['name' => $name, 'description' => '']);
}

/** A save as the product form's controller makes it: the post validated by the model's form, then saved. */
$saveItem = static function (array $data) use ($app, $factory, &$logged): array {
    $logged = [];
    $app->setUserState('com_alfa.edit.item.data', null);
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $controller = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
    $app->getInput()->post->set('jform', $data);
    $form = $model->getForm($data, false);
    $valid = $form ? $model->validate($form, $data) : false;

    if ($valid === false) {
        return ['saved' => false, 'error' => implode(' ', array_map(static fn (mixed $e): string => $e instanceof \Throwable ? $e->getMessage() : (string) $e, $model->getErrors()))];
    }

    $valid = (new \ReflectionMethod($controller, 'preSaveHook'))->invoke($controller, $model, $valid);
    $saved = $model->save($valid);
    $app->setUserState('com_alfa.edit.item.data', null);
    $error = $model->getError();

    return ['saved' => $saved, 'error' => $saved ? '' : trim(($error instanceof \Throwable ? $error->getMessage() : (string) $error) . ' ' . implode(' ', $logged)), 'id' => (int) $model->getState('item.id')];
};
$product = static function (string $sku, string $name, array $categories, array $more = []) use ($saveItem): int {
    $result = $saveItem($more + ['id' => 0, 'state' => 1, 'sku' => $sku, 'id_category_default' => $categories[0], 'categories' => $categories,
        'manufacturers' => [], 'name_en_gb' => $name, 'alias_en_gb' => strtolower(str_replace(' ', '-', $name))]);

    if (!$result['saved']) {
        throw new \RuntimeException('The product ' . $name . ' was not made: ' . $result['error']);
    }

    return $result['id'];
};
$column = static fn (string $sql): array => array_map('intval', $db->setQuery($sql)->loadColumn() ?: []);
$labelsOf = static fn (int $id): array => $column('SELECT label_id FROM #__alfa_item_labels WHERE item_id = ' . $id . ' ORDER BY label_id');
$makersOf = static fn (int $id): array => $column('SELECT manufacturer_id FROM #__alfa_items_manufacturers WHERE item_id = ' . $id . ' ORDER BY manufacturer_id');
$categoriesOf = static fn (int $id): array => $column('SELECT category_id FROM #__alfa_items_categories WHERE item_id = ' . $id . ' ORDER BY category_id');
$methodsOf = static fn (int $id): array => $column('SELECT shipment_id FROM #__alfa_items_shipments WHERE item_id = ' . $id . ' AND combination_id = 0 ORDER BY shipment_id');
$replacedOf = static fn (int $id): array => $column('SELECT page_section_id FROM #__alfa_item_sections WHERE item_id = ' . $id . ' ORDER BY ordering, id');
$linksOf = static fn (int $id): array => $column('SELECT linked_item_id FROM #__alfa_items_links WHERE item_id = ' . $id . ' ORDER BY ordering');
$setState = static function (string $table, int $id, int $state) use ($db): void {
    $db->setQuery('UPDATE ' . $db->quoteName($table) . ' SET state = ' . $state . ' WHERE id = ' . $id)->execute();
};

/** The product's edit form, filled as the screen fills it. */
$formOf = static function (int $id) use ($factory, $app): \Joomla\CMS\Form\Form {
    $app->setUserState('com_alfa.edit.item.data', null);
    $model = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $model->setState('item.id', $id);

    return $model->getForm([], true);
};
/** The markup's elements matching an XPath query. */
$dom = static function (string $html, string $query): array {
    $document = new \DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
    libxml_clear_errors();

    return iterator_to_array((new \DOMXPath($document))->query($query) ?: []);
};
/** A drawn list: each option's value, text, and whether it is disabled and selected, in their order. */
$optionsIn = static function (string $html) use ($dom): array {
    return array_map(static fn (\DOMElement $option): array => [
        'value' => $option->getAttribute('value'),
        'text' => trim($option->textContent),
        'disabled' => $option->hasAttribute('disabled'),
        'selected' => $option->hasAttribute('selected'),
    ], $dom($html, '//option'));
};
/** What a browser posts of a drawn list: the selected options that are not disabled. */
$postedOf = static fn (array $options): array => array_values(array_map(static fn (array $option): string => $option['value'], array_filter($options, static fn (array $option): bool => $option['selected'] && !$option['disabled'])));
/** The options of the run's records in a drawn list, as "text" with ", disabled" when it cannot be chosen. */
$listed = static fn (array $options, array $values): array => array_values(array_map(
    static fn (array $option): string => $option['text'] . ($option['disabled'] ? ', disabled' : ''),
    array_filter($options, static fn (array $option): bool => \in_array((int) $option['value'], $values, true)),
));

/**
 * The Labels tab as drawn: each row's label id, name and mark, and the post a browser sends of it (a ticked row's
 * tick, and the row's three selects, ticked or not).
 */
$labelsTab = static function (int $id) use ($formOf, $dom): array {
    $html = (string) $formOf($id)->getField('labels')->input;
    $rows = [];
    $post = [];

    foreach ($dom($html, '//tbody/tr') as $tr) {
        $box = $dom($tr->ownerDocument->saveHTML($tr), '//input[@type="checkbox"]')[0] ?? null;

        if (!$box instanceof \DOMElement || preg_match('/\[(\d+)\]\[on\]$/', $box->getAttribute('name'), $m) !== 1) {
            continue;
        }

        $labelId = (int) $m[1];
        $cell = $tr->getElementsByTagName('td')->item(0);
        $spans = $cell instanceof \DOMElement ? $cell->getElementsByTagName('span') : null;
        $rows[$labelId] = trim((string) $spans?->item(0)?->textContent) . ((string) $spans?->item(1)?->textContent !== '' ? ' (' . trim((string) $spans?->item(1)?->textContent) . ')' : '');
        $post[$labelId] = $box->hasAttribute('checked') ? ['on' => '1'] : [];

        foreach ($dom($tr->ownerDocument->saveHTML($tr), '//select') as $select) {
            if (preg_match('/\[(\w+)\]$/', $select->getAttribute('name'), $k) === 1) {
                $chosen = $dom($select->ownerDocument->saveHTML($select), '//option[@selected]')[0] ?? null;
                $post[$labelId][$k[1]] = $chosen instanceof \DOMElement ? $chosen->getAttribute('value') : '';
            }
        }
    }

    return ['rows' => $rows, 'post' => $post];
};
