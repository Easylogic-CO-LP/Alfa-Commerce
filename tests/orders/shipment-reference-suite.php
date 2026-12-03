<?php

/**
 * A CARRIER FINDS ITS OWN SHIPMENT BY THE REFERENCE ITS MESSAGE NAMES.
 *
 * A carrier's message (a webhook, a status it is asked for) names the parcel by the number the booking stored as its
 * tracking number. ShipmentsPlugin::shipmentByReference() answers the plugin's own shipment holding that number
 * (ShipmentLedger::byReference()) as the canonical reader: the number matched whole and byte for byte, only a shipment
 * recorded as the plugin's, the newest when several of its shipments hold it. The plugin reads no shipment table
 * itself.
 *
 *   [SR1] ★ the carrier's shipment by the number its booking stored: that shipment, as the reader, its row loaded as
 *         getShipment() loads it (the method's record in ->params).
 *   [SR2] ★ letter case and trailing spaces are part of the number: the same number in other letters names the other
 *         shipment that holds it so, and the number with a trailing space names none.
 *   [SR3] ★ never another carrier's: a number only another carrier's shipment holds names none for this carrier, and
 *         that carrier finds it.
 *   [SR4] the newest of several of the carrier's shipments holding one number answers.
 *   [SR5] an empty reference, a number no shipment holds, and a carrier with no element answer null.
 *   [SR6] the reader is offered to extensions as read only, and the plugin base's class documentation shows it with the
 *         booking lock.
 *   [T1]  every table holds exactly the rows it held, read on a second connection.
 *
 * Fixtures: shipments of this run's own carriers on an order id above every order, written inside a transaction that is
 * rolled back; nothing is committed.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/shipment-reference-suite.php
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

use Alfa\Component\Alfa\Administrator\Event\Shipments\CalculateShippingCostEvent;
use Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Site\Service\Order\Shipment;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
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
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
}

echo "A carrier finds its own shipment by the reference its message names\n", str_repeat('=', 70), "\n";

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

$before = $census();
// When the run began: a parcel the ledger commits owes the shop's reconciliation check a delayed run that no id of the
// run names. The run's parcels are written by SQL inside a transaction that is rolled back, so they owe none; the
// teardown withdraws those owed since then all the same, and the census proves none is left (DelayedRuns).
$since = DelayedRuns::since(db: $db);
$run = bin2hex(random_bytes(3));
$mine = 'srmine' . $run;
$theirs = 'srtheirs' . $run;
$number = 'SR-' . strtoupper($run) . '-001';

/** A carrier of the run's own: the plugin base with nothing of a carrier but its element, asking the reader. */
$carrier = static fn (string $element): object => new class (['name' => $element, 'type' => 'alfa-shipments', 'params' => '{}']) extends ShipmentsPlugin {
    public function onCalculateShippingCost(CalculateShippingCostEvent $event): void
    {
    }

    public function onCartView($event): void
    {
    }

    public function onItemView($event): void
    {
    }

    public function find(string $reference): ?Shipment
    {
        return $this->shipmentByReference($reference);
    }
};

$db->transactionStart();

try {
    $orderId = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_orders`")->loadResult();

    /** A shipment of a carrier, by SQL, as a booking records it. */
    $parcel = static function (string $element, string $tracking) use ($db, $orderId): int {
        $row = (object) [
            'id_order' => $orderId, 'id_shipment_method' => 0, 'shipment_method_name' => 'Shipment reference suite',
            'shipment_method_type' => $element, 'id_currency' => 0, 'tracking_number' => $tracking,
            'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
        ];
        $db->insertObject('#__alfa_order_shipments', $row, 'id');

        return (int) $row->id;
    };

    $upper = $parcel($mine, $number);
    $lower = $parcel($mine, strtolower($number));
    $other = $parcel($theirs, $number . '-T');
    $older = $parcel($mine, $number . '-R');
    $newer = $parcel($mine, $number . '-R');

    $me = $carrier($mine);
    $them = $carrier($theirs);

    // [SR1]
    $found = $me->find($number);
    check('[SR1] ★ the carrier\'s shipment by the number its booking stored: that shipment, as the reader, with the method\'s record slot (->params)', [
        $found instanceof Shipment, $found?->id(), $found?->orderId(), $found?->methodType(), $found?->trackingNumber(),
        $found !== null && property_exists($found->row(), 'params'),
    ], [true, $upper, $orderId, $mine, $number, true]);

    // [SR2]
    check('[SR2] ★ letter case is part of the number: the lower-case number names the shipment that holds it so; with a trailing space, none', [
        $me->find(strtolower($number))?->id(), $me->find($number . ' ')?->id(),
    ], [$lower, null]);

    // [SR3]
    check('[SR3] ★ never another carrier\'s: its number names none for this carrier, and that carrier finds it; this carrier\'s number names none for the other', [
        $me->find($number . '-T')?->id(), $them->find($number . '-T')?->id(), $them->find($number)?->id(),
    ], [null, $other, null]);

    // [SR4]
    check('[SR4] the newest of several of the carrier\'s shipments holding one number answers', [
        $me->find($number . '-R')?->id(), $newer > $older,
    ], [$newer, true]);

    // [SR5]
    check('[SR5] an empty reference, a number no shipment holds and a carrier with no element answer null', [
        $me->find(''), $me->find($number . '-NONE'), ShipmentLedger::byReference(reference: $number, element: ''),
    ], [null, null, null]);
} finally {
    $db->transactionRollback();
    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);
}

// [SR6] The plugin base's documentation is the file's header, above its namespace, where plugin authors read it: the
// class itself carries no doc comment of its own, so the header is read from the file.
$method = new ReflectionMethod(ShipmentsPlugin::class, 'shipmentByReference');
$source = (string) file_get_contents((string) (new ReflectionClass(ShipmentsPlugin::class))->getFileName());
$classDoc = (string) strstr($source, "\nnamespace ", true);
check('[SR6] the reader is protected, marked READ ONLY for extensions and answers the reader type; the class documentation shows it and the booking lock', [
    $method->isProtected(), str_contains((string) $method->getDocComment(), '@api READ ONLY'),
    (string) $method->getReturnType(), str_contains($classDoc, '$this->shipmentByReference('), str_contains($classDoc, 'ShipmentBookingLock::run('),
], [true, true, '?' . Shipment::class, true, true]);

$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);
check('[T1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

echo "\nshipment reference: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
