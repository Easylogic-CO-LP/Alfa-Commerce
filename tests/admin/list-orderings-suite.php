<?php

/**
 * EVERY ORDER A LIST OF THE ADMINISTRATOR TAKES, THE DATABASE TAKES.
 *
 * A list model's filter_fields is the list of the orders it takes, for the list's own address and for the REST API
 * (HasFormDerivedFiltersTrait says why). Twelve lists named there what no row can be sorted by: a filter alone (the
 * discounts' period, the places' source and country, the stock alerts' item_id), or a name two columns of the query
 * answer to (created_by and modified_by: the number, and the name of the user of that number). Asked for, each was a
 * database error on the screen and a 500 over the REST API.
 *
 *   [OR1] ★ every list is read in every order it takes, asked for as its address asks for it: no read fails, and the
 *         order is the one asked for.
 *   [OR2] ★ a name that is a filter alone, or of two columns, is none of them: the list opens in its own order, as with
 *         any name it does not have; the user who made or changed a record still sorts by its column's whole name.
 *   [OR3] ★ such a filter still counts as one that narrows the list, so the filters open on a list narrowed by it.
 *
 * Reads only: nothing is written, and the visitor's state is in this process alone.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/list-orderings-suite.php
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
\define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "Every order a list of the administrator takes, the database takes\n" . str_repeat('=', 70) . "\n";

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$app->getInput()->set('option', 'com_alfa');

/** A list's model on the request of its own address, its state of another request forgotten. */
$list = static function (string $name, array $request) use ($app, $factory): ListModel {
    $input = $app->getInput();
    $input->set('view', strtolower($name));
    $input->set('list', $request['list'] ?? []);
    $input->set('filter', $request['filter'] ?? []);
    $context = (new ReflectionProperty(ListModel::class, 'context'))->getValue($factory->createModel($name, 'Administrator', ['ignore_request' => true]));
    $app->setUserState($context . '.list', null);
    $app->setUserState($context . '.filter', null);

    return $factory->createModel($name, 'Administrator');
};

/** The orders a list takes. */
$orders = static fn (ListModel $model): array => (array) (new ReflectionProperty(ListModel::class, 'filter_fields'))->getValue($model);

$lists = [];

foreach (glob(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/*sModel.php') ?: [] as $file) {
    $name = basename($file, 'Model.php');
    $model = $factory->createModel($name, 'Administrator', ['ignore_request' => true]);

    if ($model instanceof ListModel) {
        $lists[$name] = $orders($model);
    }
}

// OR1
$failed = [];
$asked = 0;

foreach ($lists as $name => $names) {
    foreach ($names as $order) {
        $asked++;
        $model = $list($name, ['list' => ['fullordering' => $order . ' ASC', 'limit' => 5]]);
        $taken = (string) $model->getState('list.ordering');

        try {
            $read = \is_array($model->getItems());
        } catch (Throwable) {
            $read = false;
        }

        if (!$read || $taken !== $order) {
            $failed[$name][] = $order;
        }
    }
}

echo '  note [OR1] ', \count($lists), " lists, {$asked} orders\n";
$check('[OR1] there are lists to ask, with orders', [\count($lists) > 25, $asked > 250], [true, true]);
$check('[OR1] ★ every list is read in every order it takes', $failed, []);

// OR2
$none = [
    'Discounts' => ['created_by', 'modified_by', 'period'],
    'Places' => ['source', 'country'],
    'Stockalerts' => ['item_id'],
] + array_fill_keys(['Categories', 'Currencies', 'Items', 'Labels', 'Manufacturers', 'Pagesections', 'Payments', 'Shipments', 'Taxes'], ['created_by', 'modified_by']);
$opened = [];
$own = [];

foreach ($none as $name => $names) {
    $default = (string) $list($name, [])->getState('list.ordering');

    foreach ($names as $order) {
        $model = $list($name, ['list' => ['fullordering' => $order . ' ASC', 'limit' => 5]]);
        $opened["{$name} {$order}"] = [(string) $model->getState('list.ordering'), $model->isValidFilterColumn($order), \is_array($model->getItems())];
        $own["{$name} {$order}"] = [$default, false, true];
    }
}

$check('[OR2] ★ none of them is an order: the list opens in its own, and the REST API is told it is not one', $opened, $own);
$check('[OR2] the user who made or changed a record is, by the column\'s whole name', array_keys(array_filter(
    array_diff_key($none, ['Places' => 0, 'Stockalerts' => 0]),
    static fn (string $name): bool => array_diff(['a.created_by', 'a.modified_by'], $lists[$name]) !== [],
    ARRAY_FILTER_USE_KEY,
)), []);

// OR3
$narrowed = [];

foreach (['Discounts' => ['period', 'expired'], 'Places' => ['country', '1'], 'Stockalerts' => ['item_id', '1']] as $name => [$filter, $value]) {
    $model = $list($name, ['filter' => [$filter => $value]]);
    $model->getState();
    $narrowed[$name] = (string) ($model->getActiveFilters()[$filter] ?? '');
}

$check('[OR3] ★ the filter of that name still counts as one that narrows the list', $narrowed, ['Discounts' => 'expired', 'Places' => '1', 'Stockalerts' => '1']);

echo "\nlist orderings: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
