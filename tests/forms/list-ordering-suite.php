<?php

/**
 * A LIST'S SORT SELECT SHOWS THE ORDER THE LIST OPENS IN, SO THE FIRST CHANGE OF A FILTER KEEPS THAT ORDER.
 *
 * Joomla fills a list's filter form from the user's state, and on the first open, with no state yet, the sort select
 * (list[fullordering]) shows the default its filter form gives it, whatever order the model opened the list in. A
 * filter changed before any sort submits the form with that select, and the list is then sorted by what it showed. So
 * the sort select of each filter form defaults to the order its model opens the list in: the ordering and direction
 * populateState() declares.
 *
 * What this pins, without a database:
 *
 *   [LO1] ★ the Discounts and Taxes lists open in the order the rules apply (a.ordering ASC), and their sort selects
 *         show that order.
 *   [LO2] ★ every administrator list whose model declares the order it opens in: the sort select of its filter form
 *         defaults to that order and offers it. A model that declares none is named and left out.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/forms/list-ordering-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
// The administrator directory from __DIR__, booted through administrator/includes like the real backend.
define('JPATH_BASE', \dirname(__DIR__, 4));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=discounts';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();

$component = JPATH_ADMINISTRATOR . '/components/com_alfa';
$pass = 0;
$fail = 0;

/**
 * @param string $what What is being asserted, in words.
 * @param mixed  $got  What the code did.
 * @param mixed  $want What it had to do.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
};

/**
 * The order a list model opens in, as its populateState() declares it: "<ordering> <direction>", or null when it
 * declares none (both defaults null, or no model of that name).
 */
$opensIn = static function (string $list): ?string {
    $class = 'Alfa\\Component\\Alfa\\Administrator\\Model\\' . ucfirst($list) . 'Model';

    if (!class_exists($class)) {
        return null;
    }

    $parameters = (new ReflectionMethod($class, 'populateState'))->getParameters();
    $defaults = [];

    foreach (\array_slice($parameters, 0, 2) as $parameter) {
        $defaults[] = $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : null;
    }

    [$ordering, $direction] = $defaults + [null, null];

    return \is_string($ordering) && $ordering !== '' && \is_string($direction) && $direction !== '' ? $ordering . ' ' . strtoupper($direction) : null;
};

/** The sort select of a list's filter form: its default and the values it offers; null when the form has none. */
$sortSelect = static function (string $list) use ($component): ?array {
    $xml = simplexml_load_file($component . '/forms/filter_' . $list . '.xml');
    $field = $xml === false ? [] : ($xml->xpath('//fields[@name="list"]/field[@name="fullordering"]') ?: []);

    if ($field === []) {
        return null;
    }

    $options = [];

    foreach ($field[0]->option as $option) {
        $options[] = (string) $option['value'];
    }

    return ['default' => (string) ($field[0]['default'] ?? ''), 'options' => $options];
};

echo "A list's sort select shows the order the list opens in\n", str_repeat('=', 70), "\n";

// [LO1] the lists of the rules
echo "\nthe Discounts and Taxes lists\n";

foreach (['discounts' => 'Discounts', 'taxes' => 'Taxes'] as $list => $name) {
    $select = $sortSelect($list);
    $check("[LO1] ★ the {$name} list opens in the order the rules apply, and its sort select shows that order",
        [$opensIn($list), $select['default'] ?? null, \in_array('a.ordering ASC', $select['options'] ?? [], true)],
        ['a.ordering ASC', 'a.ordering ASC', true]);
}

// [LO2] every list
echo "\nevery administrator list\n";

$forms = glob($component . '/forms/filter_*.xml') ?: [];
$judged = 0;
$apart = [];
$undeclared = [];

foreach ($forms as $form) {
    $list = substr(basename($form, '.xml'), \strlen('filter_'));
    $select = $sortSelect($list);
    $order = $opensIn($list);

    if ($select === null || $order === null) {
        $undeclared[] = $list;

        continue;
    }

    $judged++;

    if ($select['default'] !== $order || !\in_array($order, $select['options'], true)) {
        $apart[$list] = ['opens in' => $order, 'select shows' => $select['default']];
    }
}

if ($undeclared !== []) {
    echo '  note  left out, no sort select or no declared order: ', implode(', ', $undeclared), "\n";
}

$check('[LO2] the filter forms were found and judged', \count($forms) >= 20 && $judged >= 20, true);
$check('[LO2] ★ every list\'s sort select defaults to the order its model opens it in, and offers it', $apart, []);

echo "\nlist ordering: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
