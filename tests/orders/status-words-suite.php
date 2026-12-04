<?php

/**
 * AN ORDER STATUS IS NAMED TO STAFF IN THEIR OWN LANGUAGE: THE REFUSAL TO RENAME A CHECKOUT FIELD A STATUS E-MAIL NAMES,
 * AND THE ORDER STATUSES LIST'S STOCK COLUMN.
 *
 *   [W1] ★ renaming a checkout field whose code {field_<name>} is in a status e-mail is refused naming the status as the
 *        Order Statuses list shows it to the reader (his language, else the shop's default language), and the e-mail's
 *        language as the status form's tabs show it (the language's native title), whatever language the text that
 *        names the field is in. Read as English and, where the shop has the Greek pack and a Greek content language,
 *        as Greek.
 *   [W2] the words of that refusal hold the status's name in quotes and the language, in en-GB.
 *   [W3] the Order Statuses list says its headings and the stock action of each status through language keys (it
 *        printed "Keep in stock" and "Remove from stock" as written), and its Name heading sorts by a column the list
 *        takes.
 *   [W4] no list of the administrator gives a heading as written words: every searchtools.sort heading is a key.
 *   [T1] the status's language row is as it was, read on a second connection.
 *
 * Read only, but for one status e-mail text written inside a transaction that is rolled back.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/status-words-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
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
$config = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($config->get('dbtype'), [
    'host' => $config->get('host'), 'user' => $config->get('user'), 'password' => $config->get('password'),
    'database' => $config->get('db'), 'prefix' => $db->getPrefix(),
]);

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

// The application language a piece of work runs under, put back after: Text and the language tables read it.
$under = static function (Language $language, callable $work) use ($app): mixed {
    $was = $app->getLanguage();
    $app->loadLanguage($language);
    Factory::$language = $language;

    try {
        return $work();
    } finally {
        $app->loadLanguage($was);
        Factory::$language = $was;
    }
};

$readerOf = static function (string $tag): Language {
    $language = new Language($tag, false);
    $language->load('com_alfa', JPATH_ADMINISTRATOR);

    return $language;
};

echo "An order status is named to staff in their own language\n", str_repeat('=', 70), "\n";

$languages = LanguageHelper::getLanguages('lang_code') ?: [];
$tables = array_map('strtolower', $db->getTableList());
$statusTable = static fn (string $code): string => '#__alfa_orders_statuses_' . MultilingualHelper::normaliseTag($code);
$withTable = array_values(array_filter(array_keys($languages), static fn (string $code): bool => \in_array(strtolower($db->replacePrefix($statusTable($code))), $tables, true)));
$factory = $app->bootComponent('com_alfa')->getMVCFactory();

// ── W1, W2 ──────────────────────────────────────────────────────────────────
echo "W1 the refusal to rename a field a status e-mail names\n";

try {
    $english = $readerOf('en-GB');
    $check('[W2] the customer e-mail of a status: its name in quotes, then the language', $english->_('COM_ALFA_FORMFIELD_RENAME_USED_BY_EMAIL_CUSTOMER'), 'the customer e-mail of the status "%1$s" (%2$s)');
    $check('[W2] the administrator e-mail of a status: its name in quotes, then the language', $english->_('COM_ALFA_FORMFIELD_RENAME_USED_BY_EMAIL_ADMIN'), 'the administrator e-mail of the status "%1$s" (%2$s)');

    $status = (int) $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_orders_statuses') . ' ORDER BY ' . $db->quoteName('id') . ' LIMIT 1')->loadResult();

    if ($status <= 0 || $withTable === []) {
        echo "  skip  W1: the shop has no order status with a language table\n";
    } else {
        // The text naming the field is in the last content language: with two, not the reader's own for one of them.
        $textCode = $withTable[\count($withTable) - 1];
        $textTable = $statusTable($textCode);
        $readRow = static fn ($connection): ?string => $connection->setQuery(
            'SELECT ' . $connection->quoteName('email_positions_customer') . ' FROM ' . $connection->quoteName($textTable)
            . ' WHERE ' . $connection->quoteName('id_orderstatus') . ' = ' . $status,
        )->loadResult();
        $rowBefore = $readRow($oracle);
        $probe = 'w1probe' . bin2hex(random_bytes(3));
        $model = $factory->createModel('Formfield', 'Administrator', ['ignore_request' => true]);
        $uses = new ReflectionMethod($model, 'usesOfName');
        $listed = static function () use ($factory, $status): string {
            $list = $factory->createModel('Orderstatuses', 'Administrator', ['ignore_request' => true]);
            $list->setState('list.limit', 0);

            foreach ($list->getItems() ?: [] as $row) {
                if ((int) $row->id === $status) {
                    return (string) $row->name;
                }
            }

            return '';
        };

        $readers = ['en-GB' => $english];

        if (is_file(JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini') && isset($languages['el-GR']) && \in_array('el-GR', $withTable, true)) {
            $readers['el-GR'] = $readerOf('el-GR');
        } else {
            echo "  skip  the Greek reader: the shop has no Greek pack or no Greek content language\n";
        }

        $db->transactionStart();

        try {
            $affected = $db->setQuery(
                'UPDATE ' . $db->quoteName($textTable) . ' SET ' . $db->quoteName('email_positions_customer')
                . ' = CONCAT(COALESCE(' . $db->quoteName('email_positions_customer') . ", ''), " . $db->quote(' {field_' . $probe . '}') . ')'
                . ' WHERE ' . $db->quoteName('id_orderstatus') . ' = ' . $status,
            )->execute() ? $db->getAffectedRows() : 0;

            if ($affected !== 1) {
                echo "  skip  W1: the status #{$status} has no row in {$textCode}\n";
            } else {
                $title = (string) ($languages[$textCode]->title_native ?? '') !== '' ? (string) $languages[$textCode]->title_native : $textCode;

                foreach ($readers as $tag => $reader) {
                    [$got, $name] = $under($reader, static fn (): array => [$uses->invoke($model, $probe), $listed()]);
                    $check("[W1] ★ as {$tag}: the status's name is the list's, the language the form tab's ({$name}, {$title})", $got, [sprintf($reader->_('COM_ALFA_FORMFIELD_RENAME_USED_BY_EMAIL_CUSTOMER'), $name, $title)]);
                    $check("[W1] as {$tag}: the list names the status", $name !== '', true);
                }

                if (isset($readers['el-GR']) && $textCode !== 'el-GR') {
                    $greekName = $under($readers['el-GR'], $listed);
                    $englishName = $under($english, $listed);
                    echo "  note  the status reads \"{$englishName}\" in English and \"{$greekName}\" in Greek\n";
                }
            }
        } finally {
            $db->transactionRollback();
        }

        $check('[T1] the status\'s e-mail text is as it was (second connection)', $readRow($oracle), $rowBefore);
    }
} catch (Throwable $e) {
    $stopped('W1', $e);
}

// ── W3, W4 ──────────────────────────────────────────────────────────────────
echo "W3 the Order Statuses list's words\n";

try {
    $template = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/orderstatuses/default.php');
    $check('[W3] no stock action as written words', [str_contains($template, "'Keep in stock'"), str_contains($template, "'Remove from stock'")], [false, false]);
    $check('[W3] the stock action of a status is its key', str_contains($template, "Text::_(\$item->stock_operation ? 'COM_ALFA_ORDERSTATUS_STOCK_KEEP' : 'COM_ALFA_ORDERSTATUS_STOCK_REMOVE')"), true);
    $check('[W3] the headings are keys', [str_contains($template, "'searchtools.sort', 'COM_ALFA_ORDERSTATUSES_NAME', 'name'"), str_contains($template, "'searchtools.sort', 'COM_ALFA_FORM_LBL_STOCK_OPERATION', 'a.stock_operation'")], [true, true]);

    foreach (['COM_ALFA_ORDERSTATUSES_NAME', 'COM_ALFA_FORM_LBL_STOCK_OPERATION', 'COM_ALFA_ORDERSTATUS_STOCK_KEEP', 'COM_ALFA_ORDERSTATUS_STOCK_REMOVE'] as $key) {
        $check("[W3] {$key} has en-GB words", $readerOf('en-GB')->hasKey($key), true);
    }

    $list = $factory->createModel('Orderstatuses', 'Administrator', ['ignore_request' => true]);
    $fields = (new ReflectionProperty($list, 'filter_fields'))->getValue($list);
    $check('[W3] the Name heading sorts by a column the list takes', [\in_array('name', $fields, true), \in_array('a.stock_operation', $fields, true)], [true, true]);

    $written = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all("/searchtools\.sort'\s*,\s*'([^']*)'/", (string) file_get_contents($file->getPathname()), $found);

        foreach ($found[1] as $heading) {
            // Empty is the ordering column's heading, an icon with its own key (JGRID_HEADING_ORDERING).
            if (!preg_match('/^([A-Z][A-Z0-9_]+)?$/', $heading)) {
                $written[] = basename(\dirname($file->getPathname())) . '/' . $file->getFilename() . ': ' . $heading;
            }
        }
    }

    $check('[W4] every list heading of the administrator is a key', $written, []);
} catch (Throwable $e) {
    $stopped('W3', $e);
}

echo "\nstatus words: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
