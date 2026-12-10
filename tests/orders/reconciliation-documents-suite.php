<?php

/**
 * THE ORDER SCREEN NAMES THE DOCUMENT THAT DIFFERS, AND OPENS ITS CORRECTION.
 *
 * The reconciliation panel's verdict "needs reconciliation" says that the order's documents no longer agree with the
 * order; the facts now say which documents, and the panel links each to the action the Documents panel offers on it.
 *
 *   [R1] ★ an order line removed after its invoice: the invoice is named, for a claim beyond what the order holds,
 *        under the number it was issued with;
 *   [R2] two invoices, the line removed named by the second alone: only the second is named;
 *   [R3] a tax rate changed after the invoice: the invoice is named for a mismatch, not for a claim;
 *   [R4] an order its invoice matches, and one invoiced in part: nothing is named;
 *   [R5] a discount given after the invoice (a member no document names): every sales document is named, any of
 *        them can be corrected from;
 *   [R6] a delivery note is never named for a claim: only the sales documents a correction is issued from;
 *   [P1] ★ the panel draws "From document X: issue a correcting document" as a link to the correction the Documents
 *        panel drew for that document;
 *   [P2] a document whose correction is not on the page (no right to issue) is named, with no link;
 *   [P3] a mismatched document whose Void & Replace is on the page links to it, with its own words; one without it
 *        links to its correction, which says why none is issued.
 *
 * Read only: the facts are figured from rows held in memory (ReconciliationFacts::fromRows(), which issues no query)
 * and the panel is drawn for a stand in of the order screen. Nothing of the shop's is written: the amounts are in a
 * currency of the run's own, in this process's copy of the currencies (harness OwnCurrencies), and the shop's document
 * types are read; when the shop's invoice type does not draw on the sales pool, it does in this process's copy of the
 * document types. The last arm reads that no row of the shop's changed (ProcessSeam::untouched()).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/reconciliation-documents-suite.php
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
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCurrencies.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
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

$db = $container->get('DatabaseDriver');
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

$currencyId = OwnCurrencies::make($db, name: 'reconciliation-documents ' . bin2hex(random_bytes(3)));

// The arms read the invoice type as drawing on the sales pool. When the shop's does not, it does in this process's copy
// of the document types (ProcessSeam), set before the type registry is first read, as it keeps what it read.
$invoicePool = $db->setQuery(
    'SELECT ' . $db->quoteName('quantity_pool') . ' FROM ' . $db->quoteName('#__alfa_document_types') . ' WHERE ' . $db->quoteName('alias') . ' = ' . $db->quote(DocumentHelper::TYPE_INVOICE),
)->loadResult();

if ($invoicePool !== null && (string) $invoicePool !== DocumentHelper::POOL_SALES) {
    ProcessSeam::engage($db, 'alfa_document_types');
    ProcessSeam::update('alfa_document_types', ['quantity_pool' => DocumentHelper::POOL_SALES], ['alias' => DocumentHelper::TYPE_INVOICE]);
    echo "  note the shop's invoice type draws on the " . $invoicePool . " pool: the sales pool in this process's copy\n";
}

if (DocumentHelper::poolOf(DocumentHelper::TYPE_INVOICE) !== DocumentHelper::POOL_SALES) {
    echo "  the site has no core.invoice document type, which the installer seeds and a core type cannot be deleted: an installation that did not finish; nothing run\n";
    exit(1);
}

$currency = Currency::loadById($currencyId)->atScale(2);

/**
 * The facts of an order held in memory.
 *
 * $lines: order line id => [amount, quantity, tax rate]. $rules: rule id => discount value. $documents: document id
 * => [type, number, [[line type, amount, source, quantity, tax rate], ...]], every one issued; source is the order line
 * an item line names, or the rule an adjustment line names.
 */
$facts = static function (array $lines, array $documents, array $rules = []) use ($currency): object {
    $rows = ['lines' => [], 'shipments' => [], 'contributions' => [], 'rules' => [], 'documents' => [], 'document_items' => []];

    foreach ($lines as $id => [$amount, $quantity, $rate]) {
        $rows['lines'][] = (object) ['id' => $id, 'id_item' => 4242, 'id_combination' => null, 'quantity' => $quantity, 'tax_rate' => $rate, 'total_price_tax_incl' => $amount];
    }

    foreach ($rules as $id => $value) {
        $rows['rules'][] = (object) ['id' => $id, 'value_tax_incl' => $value, 'discount_class' => 'order'];
    }

    foreach ($documents as $id => [$type, $number, $items]) {
        $total = 0;

        foreach ($items as [$lineType, $amount, $source, $quantity, $rate]) {
            $rows['document_items'][] = (object) [
                'id_document' => $id,
                'id_order_item' => $lineType === DocumentHelper::LINE_ITEM ? $source : null,
                'id_source' => $lineType === DocumentHelper::LINE_ITEM ? null : $source,
                'id_item' => null,
                'id_combination' => null,
                'line_type' => $lineType,
                'name' => 'Suite line',
                'quantity' => $quantity,
                'tax_rate' => $rate,
                'total_tax_incl' => $amount,
            ];
            $total += Money::of((float) $amount, $currency)->getMinorUnits();
        }

        $rows['documents'][] = (object) [
            'id' => $id, 'doc_type' => $type, 'status' => DocumentHelper::STATUS_ISSUED, 'number_formatted' => $number,
            'currency_scale' => 2, 'total_tax_incl' => Money::ofMinor($total, $currency)->getAmount(),
        ];
    }

    return ReconciliationFacts::fromRows($rows, $currency);
};

/** The documents named, as [id, number, over claims, mismatches]. */
$named = static fn (object $facts): array => array_map(
    static fn (object $d): array => [$d->id, $d->number, $d->over_claims, $d->mismatches],
    $facts->differing_documents,
);

$item = DocumentHelper::LINE_ITEM;
$invoice = DocumentHelper::TYPE_INVOICE;

// ── R: which documents the facts name ───────────────────────────────────
echo "R the documents that differ\n";

// Two lines invoiced, then line 2 removed: the invoice claims a line the order no longer holds.
$removed = $facts([1 => ['24.80', 1, '24.000']], [7 => [$invoice, 'INV-0007', [[$item, '24.80', 1, 1, '24.000'], [$item, '12.40', 2, 1, '24.000']]]]);
$check('[R1] the order needs reconciliation', $removed->needs_reconciliation, true);
$check('[R1] the invoice is named, for a claim, under its number', $named($removed), [[7, 'INV-0007', true, false]]);

$second = $facts(
    [1 => ['24.80', 2, '24.000']],
    [
        7 => [$invoice, 'INV-0007', [[$item, '12.40', 1, 1, '24.000']]],
        9 => [$invoice, 'INV-0009', [[$item, '12.40', 1, 1, '24.000'], [$item, '5.00', 2, 1, '24.000']]],
    ],
);
$check('[R2] only the invoice that names the removed line is named', $named($second), [[9, 'INV-0009', true, false]]);

$rated = $facts([1 => ['24.80', 1, '13.000']], [7 => [$invoice, 'INV-0007', [[$item, '24.80', 1, 1, '24.000']]]]);
$check('[R3] a rate changed after the invoice names it for a mismatch, not a claim', $named($rated), [[7, 'INV-0007', false, true]]);

$matching = $facts([1 => ['24.80', 1, '24.000']], [7 => [$invoice, 'INV-0007', [[$item, '24.80', 1, 1, '24.000']]]]);
$check('[R4] an order its invoice matches names nothing', [$matching->needs_reconciliation, $named($matching)], [false, []]);
$inPart = $facts([1 => ['49.60', 2, '24.000']], [7 => [$invoice, 'INV-0007', [[$item, '24.80', 1, 1, '24.000']]]]);
$check('[R4] an order invoiced in part names nothing', [$inPart->needs_reconciliation, $named($inPart)], [false, []]);

$discounted = $facts([1 => ['24.80', 1, '24.000']], [7 => [$invoice, 'INV-0007', [[$item, '24.80', 1, 1, '24.000']]]], [3 => '-5.00']);
$check('[R5] a discount given after the invoice names the sales document to correct from', $named($discounted), [[7, 'INV-0007', true, false]]);

if (DocumentHelper::poolOf(DocumentHelper::TYPE_DELIVERY_NOTE) !== DocumentHelper::POOL_SALES) {
    $noted = $facts(
        [1 => ['24.80', 1, '24.000']],
        [
            7 => [$invoice, 'INV-0007', [[$item, '24.80', 1, 1, '24.000'], [$item, '12.40', 2, 1, '24.000']]],
            8 => [DocumentHelper::TYPE_DELIVERY_NOTE, 'DN-0008', [[$item, '24.80', 1, 1, '24.000'], [$item, '12.40', 2, 1, '24.000']]],
        ],
    );
    $check('[R6] the delivery note of the removed line is not named for a claim', $named($noted), [[7, 'INV-0007', true, false]]);
}

// ── P: the panel ────────────────────────────────────────────────────────
echo "P the panel\n";

// The order screen as the panel reads it: the order with its facts, the modals the Documents panel drew, and a viewer
// who may not issue (the panel's own correction entrance is not drawn).
$draw = static function (object $facts, array $modals): string {
    $screen = new class () {
        public object $item;

        public array $documentModals = [];

        public function getCurrentUser(): User
        {
            return new User(0);
        }
    };
    $screen->item = (object) ['id' => 1, 'reconciliation_facts' => $facts];
    $screen->documentModals = $modals;
    $render = function (): string {
        ob_start();
        include JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_reconciliation.php';

        return (string) ob_get_clean();
    };

    return \Closure::bind($render, $screen, $screen::class)();
};

$words = Text::sprintf('COM_ALFA_RECON_CORRECT_FROM', 'INV-0007');
$html = $draw($removed, [7 => ['correct' => 'correctionModal-7']]);
$check('[P1] the panel names the invoice in the words asked for', str_contains($html, $words), true);
$check('[P1] as a link to the invoice\'s own correction', (bool) preg_match('~<a href="#correctionModal-7" data-bs-toggle="modal">\s*<span class="icon-wrench[^"]*" aria-hidden="true"></span>' . preg_quote($words, '~') . '\s*</a>~', $html), true);

$html = $draw($removed, []);
$check('[P2] with no correction on the page the invoice is still named', str_contains($html, $words), true);
$check('[P2] and nothing links to a modal that is not there', str_contains($html, 'href="#correctionModal-7"'), false);

$html = $draw($rated, [7 => ['correct' => 'correctionModal-7', 'replace' => 'replacementModal-7']]);
$check('[P3] a mismatched invoice links to its Void & Replace', str_contains($html, 'href="#replacementModal-7"'), true);
$check('[P3] in its own words', str_contains($html, Text::sprintf('COM_ALFA_RECON_REPLACE_FROM', 'INV-0007')), true);
$html = $draw($rated, [7 => ['correct' => 'correctionModal-7']]);
$check('[P3] without Void & Replace on the page it links to its correction', str_contains($html, 'href="#correctionModal-7"'), true);

$check('[T1] no shop row was changed: the run\'s currency was this process\'s copy alone', ProcessSeam::untouched(), []);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
