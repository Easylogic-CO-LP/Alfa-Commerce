<?php

/**
 * THE ADMINISTRATOR SAYS WHAT A PERSON READS IN WORDS OF THE SITE'S LANGUAGE, NEVER IN ENGLISH WRITTEN INTO ITS CODE.
 *
 * Some sentences a person reads were English written into the scripts and controllers, so a Greek administrator read
 * them in English: the orders list after a status change from the list (Order #12 -> Shipped, Failed to update status,
 * Network error: status not saved, Server error: and the server's own text) and when the list could not be drawn
 * again; Request failed, or the browser's own words for an answer it could not read, after the variants' Set stock and
 * the downloads' Upload, Replace and Delete, in quick edit and on the Tools screen; the media zone's address checks
 * (Invalid URL format, Only HTTP/HTTPS URLs are allowed, HTTP 404, Connection failed:); a document's PDF that is gone
 * (Document #5 does not exist.), and an item field's action whose field is gone. Each now says it with a word of the
 * site's language.
 *
 *   [V1] ★ the orders list: its status change and its refresh say every sentence with a word (saved, not saved, no
 *        answer, the list not drawn again), registered by the orders page; it reads the answer whatever its status, and
 *        an answer it cannot read says so, never the server's own text.
 *   [V2] ★ the sweep: each English sentence found in the administrator's scripts and controllers is gone, its word in
 *        its place.
 *   [V3] ★ no administrator script (media/js/admin and the scripts of the administrator's templates, layouts and
 *        fields) shows English of its own: no English message given to Alfa's notice or dialogs, no English fallback
 *        after a message, no English written into the page, no caught error's own message (the browser's words) unless
 *        the script made that error with the site's words.
 *   [V4] ★ no administrator controller answers, refuses or throws to the screen an English sentence of its own; the
 *        few that only a broken install or a programming slip can reach are listed with why no person reads them.
 *   [V5] the words: every word used exists in en-GB; the loader's name and the unreadable answer's sentence are on
 *        every Alfa page; every word a script reads with an English fallback is registered by a page of ours (or is
 *        Joomla's, registered by Joomla).
 *   [V6] ★ the ledgers (payments, disputes, shipments, the customer's credit), the documents, an order's status changes
 *        and stock movements, and their REST answers refuse staff with a sentence of the language file; what they still
 *        say in English is listed with why no person of the shop reads it, and a listed method or sentence that is gone
 *        fails too. A reason that is put into another sentence begins with a small letter and has no full stop.
 *   [V7] ★ the words around a reason and a list: a sentence that carries a reason ends with one full stop after it; a
 *        list whose items may hold commas takes its separator from the language file, never a ";" written into the
 *        code, which is the question mark in Greek.
 *   [V8] a text that sends staff to the Options names a tab they have, by its label, and a group of that tab.
 *
 * Nothing is run: the files are read.
 *
 *   php tests/admin/visible-english-suite.php
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/visible-english-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/**
 * The English sentences the sweep found, by file (as the repository keeps it): the text that is gone, and the text in
 * its place.
 */
const FOUND = [
    ['media/js/admin/orders-list.js', "Alfa.notify('List refresh failed; reload the page manually', 'warning');", "Alfa.notify(Joomla.Text._('COM_ALFA_ORDERS_REFRESH_FAILED'), 'warning');"],
    ['media/js/admin/orders-list.js', "Alfa.notify('Server error: ' + (cleanMsg || 'Invalid response'), 'error');", '.then(Alfa.refusal.read, function () { return null; })'],
    ['media/js/admin/orders-list.js', "Alfa.notify('Order #' + orderId + ' -> ' + statusName, 'success', 'medium');", "Alfa.notify(words('COM_ALFA_ORDERS_STATUS_SAVED', [orderId, statusName]), 'success', 'medium');"],
    ['media/js/admin/orders-list.js', "Alfa.notify(result.message || 'Failed to update status', 'error');", "? result.message || Joomla.Text._('COM_ALFA_ORDERS_STATUS_NOT_SAVED')"],
    ['media/js/admin/orders-list.js', "Alfa.notify('Network error: status not saved', 'error');", ": Joomla.Text._('COM_ALFA_ORDERS_STATUS_NO_ANSWER'), 'error');"],
    ['media/js/admin/combinations.js', "Alfa.alert(error.message || 'Request failed', { title });", "Alfa.alert(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), { title });"],
    ['media/js/admin/sync-tools.js', "throw new Error((json && json.message) || 'Request failed');", "throw new Error((json && json.message) || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"],
    ['media/js/admin/inline-edit.js', "text('COM_ALFA_INLINE_LOAD_FAILED', 'Something went wrong')", "var err = new Error((res && res.message) || text('COM_ALFA_ANSWER_UNREADABLE', ''));"],
    ['administrator/tmpl/item/edit_downloads.php', "Alfa.alert(error.message || 'Request failed');", "Alfa.alert(json.message || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"],
    ['administrator/tmpl/item/edit_combination.php', "Alfa.alert(e.message || 'Request failed');", "Alfa.alert(json.message || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"],
    ['administrator/src/Controller/MediaController.php', "'message' => 'Invalid request',", "echo new JsonResponse(null, Text::_('COM_ALFA_MEDIA_REQUEST_INCOMPLETE'), true);"],
    ['administrator/src/Controller/MediaController.php', "'Invalid URL format'", "Text::_('COM_ALFA_MEDIA_URL_INVALID')"],
    ['administrator/src/Controller/MediaController.php', "'Only HTTP/HTTPS URLs are allowed'", "Text::_('COM_ALFA_MEDIA_URL_NOT_WEB')"],
    ['administrator/src/Controller/MediaController.php', '"HTTP {$httpResponse->getStatusCode()}"', "Text::sprintf('COM_ALFA_MEDIA_URL_STATUS', \$status)"],
    ['administrator/src/Controller/MediaController.php', "'Connection failed: ' . ErrorText::of(\$e)", "Text::sprintf('COM_ALFA_MEDIA_URL_UNREACHABLE', ErrorText::of(\$refused))"],
    ['administrator/src/Controller/MediaController.php', "'URL is accessible'", "\$response['message'] = \$valid ? '' :"],
    ['administrator/src/Controller/DocumentsController.php', 'throw new RuntimeException("Document #{$id} does not exist.", 404);', 'throw DocumentRefusedException::gone(documentId: $id);'],
    ['administrator/src/Controller/DocumentsController.php', 'throw new RuntimeException($e->getMessage()', 'throw new RuntimeException(DocumentWords::said($e), 404);'],
    ['administrator/src/Controller/ItemController.php', 'throw new RuntimeException("Item field #{$fieldId} not found.");', "throw new RuntimeException(Text::_('COM_ALFA_ITEMFIELD_NOT_FOUND'));"],
];

/**
 * English in the controllers that no person reads, with why: Controller file => [the sentence's first words => why].
 */
const UNSEEN = [
    'CartController.php' => ["'Cart '" => 'a cart that names no currency: the product search reads the error page as an answer it cannot read, and says that in words'],
    'DisplayController.php' => ["'The record screen '" => 'a programming slip: thrown only for a record screen without its form controller, which no shipped screen lacks'],
    'ItemController.php' => ["'/* not found */'" => 'the body of a script file the studio asks for (a JavaScript comment), read by no person'],
    'PagesectionController.php' => ["'The section form could not be loaded.'" => 'caught by the trial itself, which logs it and says COM_ALFA_PAGESECTION_TRIAL_FAILED'],
    'TasksController.php' => ["'The Tools page is drawn by '" => 'a programming slip: thrown only when the Tools page is drawn by another view than its own'],
];

/**
 * The classes that refuse staff a payment, a refund, a dispute, a shipment, a customer's credit, a document, an order's
 * status or a stock movement.
 */
const REFUSERS = [
    'administrator/src/Service/Order/PaymentLedger.php',
    'administrator/src/Service/Order/DisputeLedger.php',
    'administrator/src/Service/Order/LedgerSupport.php',
    'administrator/src/Service/Order/OrderEvidence.php',
    'administrator/src/Service/Order/ShipmentLedger.php',
    'administrator/src/Service/Order/Transition.php',
    'administrator/src/Service/Order/InventoryBridge.php',
    'administrator/src/Service/Credit/CustomerCreditLedger.php',
    'administrator/src/Service/Credit/CreditNoteRefusedException.php',
    'api/src/Controller/OrderopsController.php',
    'administrator/src/Service/Document/AutoIssuePolicy.php',
    'administrator/src/Service/Document/CorrectionStrategies.php',
    'administrator/src/Service/Document/CreditCalculator.php',
    'administrator/src/Service/Document/CreditExclusionList.php',
    'administrator/src/Service/Document/DocumentDraft.php',
    'administrator/src/Service/Document/DocumentIssuer.php',
    'administrator/src/Service/Document/DocumentRenderer.php',
    'administrator/src/Service/Document/DocumentWords.php',
    'administrator/src/Service/Document/IncrementalCorrection.php',
    'administrator/src/Service/Document/OrderChargeLines.php',
    'administrator/src/Service/Document/OrderDocumentIssue.php',
    'administrator/src/Service/Document/OrderItemLines.php',
    'administrator/src/Service/Document/PdfLibraryMissingException.php',
    'administrator/src/Service/Document/PdfRenderer.php',
    'administrator/src/Service/Document/StockBridge.php',
    'administrator/src/Service/Document/VoidAndReplace.php',
    'administrator/src/Service/Inventory/InventoryClaimUnheldException.php',
    'administrator/src/Service/Inventory/InventoryEffectOutbox.php',
    'administrator/src/Service/Inventory/InventoryPhysicalFloorException.php',
    'administrator/src/Service/Inventory/InventoryUnitException.php',
    'administrator/src/Service/Inventory/InventoryWords.php',
    'api/src/Controller/DocumentsController.php',
];

/**
 * English those classes keep on purpose, by why: file => [a method whose every English sentence is of that kind, or
 * "method: the first words of the one sentence that is"]. A line of the log, a query and a programming exception need no
 * entry.
 */
const LEFT_IN_ENGLISH = [
    'a payment or shipment plugin reads it: the answer to its own call, its provider\'s word or a row that is not its own' => [
        'PaymentLedger.php' => [
            'supersedeAttempt', 'failCaptureWrite', 'holdRefund', 'keptWordAdded', 'wordsText', 'identifyBooked', 'figureWordElsewhere', 'holdOn',
            'releaseRefund', 'failRefundAttempt', 'wordLocked', 'reservationFor', 'heldBesideClosed', 'reservationAmountProblem', 'settleWhole',
            'splitReservation', 'unreconciledSettle', 'waitsForStaff', 'recordedReport', 'reportNamesWord', 'keepApart', 'resurface', 'beyondDecision',
            'idlessUnderKey', 'keepForStaff', 'keptAnswer', 'resolutionStands', 'refusedPart', 'ownRow',
            'keepRefusedMoney', 'keepNotTheirs', 'writerRefusal', 'factRefusal', 'pluginRefusal', 'reversalRecorded', 'disputeLinkRefusal',
            "recordReversal: a reversal must carry the provider's reference", 'recordReversal: chargeback #%d is ', 'recordReversal: ; omit the amount to reverse what is left',
            'recordReversal: %s is more than what is left of chargeback #%d',
            "recordChargeback: payment #%d: a chargeback is booked by its dispute's decision", 'recordChargeback: dispute #%d is not a dispute of payment',
            'recordChargeback: a chargeback must carry its reference', 'recordChargeback: chargeback %s is already recorded against payment',
            'createLocked: payment #%d is not %s', 'createLocked: the row names no method of %s', 'createLocked: method #%d is not a method of %s', 'LOCK_NOT_TAKEN_SENTENCE', 'WRITE_FAILED_SENTENCE',
            "refundPayment: the provider\\'s word of %s with no refund id is refund row",
            "reserveRefund: payment #%d is paid from the customer\\'s credit: refund it with refundPayment()",
        ],
        'DisputeLedger.php' => [
            'decideAndWrite: only staff close a record as recorded in error',
            "decideAndWrite: asOf() is the time of a provider\\'s word",
            "decideAndWrite: a provider\\'s word for payment #%d names no dispute id",
            'decideAndWrite: payment #%d is not money of the %s plugin',
            'decideAndWrite: no plugin',
            'decideAndWrite: Dispute #%d: the word of %s is older than the one applied',
            'targetState: a new dispute names its state: inquiry(), open()',
        ],
        'ShipmentLedger.php' => ['writerRefusal', 'carrierPartsRefusal', 'create: the row names no method of %s', 'create: method #%d is not a method of %s', 'create: ; nothing was written.'],
    ],
    'a developer reads it: a call that leaves out or misstates what the method takes' => [
        'PaymentLedger.php' => [
            'load', 'assertCreatable', 'saveWithVerdict', 'doBuilderUpdate', 'claimReference', 'classifyOwned', 'refuseLockedWrite', 'factAmountRefusal', 'settleWalletLocked',
            'createLocked: only a payment can be a wallet spend',
            'createLocked: wallet entry #%d is not a debit of order',
            'createLocked: wallet entry #%d already pays for another payment row',
            "createLocked: a wallet spend is the ledger\\'s own row",
            'refundPayment: a refund amount cannot be',
            'recordReversal: processed_at must be a UTC', 'recordChargeback: processed_at must be a UTC',
        ],
        'DisputeLedger.php' => ['closed', 'reason', 'providerLink', 'state', 'utc', 'plan: a new dispute of payment #%d states its amount: amount()'],
        'LedgerSupport.php' => ['moneyForStorage: %s of order #%d is not an amount of its money (%s given)', 'wordRefusal'],
        'ShipmentLedger.php' => ['load', 'saveVerdict', 'doBuilderCreate', 'doBuilderUpdate', 'create: create(): id_order is required', 'partsRefusal', 'taxModeRefusal', 'chainRefusal', 'basisRefusal', 'update', 'updateIfStatusWrite', 'assignItems'],
        'CustomerCreditLedger.php' => [
            'walletMoney', 'write: CustomerCreditLedger: a credit entry needs', 'write: CustomerCreditLedger: a manual entry requires a reason.',
        ],
        'CreditCalculator.php' => ['decisionRecord: does not exist, so no charge record', 'zeroOutcome'],
        'DocumentIssuer.php' => [
            'issueDraft: DocumentIssuer: id_replaces is written only by', 'issueDraft: a document cannot be issued as a replacement of #', 'issueDraft: from anywhere else.',
            'guardShape: DocumentIssuer: a draft needs id_order.', 'envelope', 'guardReplacement',
            'validateDraft: buyer_country is', 'validateDraft: characters long; a document holds a two-letter country code',
            'validateDraft: needs a resolved name.', 'validateDraft: needs a positive quantity.', 'validateDraft: needs explicit unit prices',
            'guardQuantities: credit_charges is set on', "guardQuantities: ', which is not a credit document.", 'beforeIssue',
        ],
        'OrderChargeLines.php' => ['shippingDiscountDetail', 'goodsMoneyLeft', 'creditLines', 'longDivision', 'shareBuckets'],
        'OrderItemLines.php' => ['buildSalesLines'],
        'InventoryEffectOutbox.php' => ['apply'],
    ],
    'only a draft that a plugin or another program changed, or a row no code of ours writes, is refused with it' => [
        'CreditCalculator.php' => [
            "decisionRecord: the credit's", 'decisionRecord: line names #', 'decisionRecord: , which is not a selected', 'decisionRecord: with money left to credit.',
            'decisionRecord: is selected, but', 'decisionRecord: has nothing of it left to credit.', 'decisionRecord: states no',
        ],
        'DocumentIssuer.php' => [
            'guardQuantities: : order line #', 'guardQuantities: does not belong to order #', 'guardQuantities: the buyer of this credit differs', 'statedTotal',
            'guardCharges', 'guardCreditCharges', 'normalizeLines', 'answeredDraft', 'verifyCreditCharges',
        ],
        'OrderChargeLines.php' => ['unrecordedCreditNotes', 'shippingDiscountAllocation', 'parcelParts'],
    ],
    'the log takes it; staff read a sentence of the language file beside it' => [
        'PaymentLedger.php' => ['askGateway', 'rejectMovedAttempt', 'refundDocumentRefusal', 'refundPayment: Payment #%d: money moved under report', 'reportProblem', 'surfaceUnbookedReport', 'surfaceBeyondDecision', 'markUnreconciledSettle', 'updateWrite'],
        'LedgerSupport.php' => ['writeRow'],
        'DisputeLedger.php' => ['writeActionLog'],
        'CustomerCreditLedger.php' => [
            'write: could not create the credit account row.', 'write: CustomerCreditLedger: write failed',
            'spendOnOrder: the payments ledger refused the ', 'spendOnOrder: CustomerCreditLedger: ', 'spendOnOrder: the debit ',
        ],
        'CreditCalculator.php' => ['calculate', 'judged'],
        'OrderopsController.php' => [
            'answerLinePreview: : a line was not previewed over REST', 'writeStopped', 'refundPayment: : the refund of payment #',
            'refundPayment: did not finish over REST', 'removeCoupon: was not removed over REST',
        ],
        'DocumentIssuer.php' => [
            'issueDraft: DocumentIssuer: issue failed:', 'voidDocument: DocumentIssuer: void failed:', 'replace: DocumentIssuer: void and replace failed:', 'verifyReplacement',
            'voidDocument: put stock back when it was issued', 'voidDocument: ): the units may already be sold', 'guardQuantities: (this draft claims', 'guardQuantities: in total for that line)',
        ],
        'PdfLibraryMissingException.php' => ['__construct'],
        'PdfRenderer.php' => ['pdfBytes: PdfRenderer: rendering produced no valid PDF', 'tmpDir'],
        'StockBridge.php' => ['SERVICE_CLOSING'],
        'InventoryPhysicalFloorException.php' => ['__construct'],
        'InventoryUnitException.php' => ['__construct'],
        'InventoryEffectOutbox.php' => ['drain', 'settleAbandoned'],
        'Transition.php' => ['busy'],
    ],
    'no refusal: the text a row or the order\'s history keeps of what was done, or the answer that it is done' => [
        'PaymentLedger.php' => ['writeCreatedRowEntry', 'reevaluateAfterRefundEnded', 'logIdentified', 'logFactRow', 'logEditedRow', 'walletReturnPrefix', 'logReportResolved', 'reconcileReportedRefund', 'dismissReportedRefund', 'delete: Deleted payment:'],
        'DisputeLedger.php' => ['plan: Dispute #%d is already as asked', 'write: Dispute #%d is written'],
        'ShipmentLedger.php' => ['create: Added shipment', 'writeConsequences', 'delete'],
        'CustomerCreditLedger.php' => ['applyCreditNote: Credit note', 'reverseCreditNote', 'spendOnOrder: Customer credit', 'spendOnOrder: Reversal: '],
        'AutoIssuePolicy.php' => ['issueFor'],
        'DocumentIssuer.php' => [
            'issueDraft: : shipping and fee choices recorded', 'voidDocument: Customer credit debit committed', 'voidDocument: Void of document #', 'replace: replaced by',
        ],
        'StockBridge.php' => ['applyFenced'],
        'Transition.php' => ['reportStockDeferred', 'writeConsequences'],
    ],
    'the program that sent a REST request reads it: a field or a value that is not formed right' => [
        'PaymentLedger.php' => ['staffSettle'],
        'OrderopsController.php' => [
            'lineConfiguration', 'lineQuantity', 'addPayment', 'addShipment', 'refuseParcelNote', 'updatePayment', 'methodId', 'changeStatus', 'recordDispute', 'changeDispute',
            'disputeEvidence', 'closeDispute', 'reconcileDispute', 'addCoupon', 'payFromCredit', 'issueDocument', 'issueCorrection', 'disputeBody', 'disputeValues', 'decimalField',
            'utcField', 'documentLines', 'documentCharges', 'runRowAction', 'refundAmount', 'parcelCost', 'newLineData', 'changedLineData', 'requireWord',
            'refundPayment: refund_type is derived from the amount',
        ],
        'DocumentsController.php' => ['void', 'replace', 'html', 'requireDocument'],
    ],
    'no sentence: the name of a font, or a piece of a query' => [
        'PdfRenderer.php' => ['pdfBytes: DejaVu Sans'],
        'InventoryEffectOutbox.php' => ['enqueue: INSERT IGNORE INTO', 'candidates: ASC LIMIT', 'strandedRows: ASC LIMIT'],
        'InventoryUnitException.php' => ['variantValueIds'],
    ],
];

/**
 * Reasons that are a sentence of their own inside another, so they begin with a capital letter.
 */
const OWN_SENTENCE = ['COM_ALFA_REFUSE_CREDIT_HINT'];

/**
 * Where the code joins with "; " on purpose, by why: file => how many times. Nobody of the shop reads it in their
 * language: it is a line of the log or the technical text of an exception.
 */
const JOINED_IN_ENGLISH = [
    'administrator/src/Card/CardRegistry.php' => 1,
    'administrator/src/Helper/FormErrors.php' => 1,
    'administrator/src/Helper/SetupHelper.php' => 1,
    'administrator/src/Helper/ToolRegistry.php' => 1,
    'administrator/src/Service/Document/DocumentIssuer.php' => 1,
    'administrator/src/Service/Document/StockBridge.php' => 1,
    'administrator/src/Service/Inventory/InventoryProjectionMismatchException.php' => 1,
    'administrator/src/Service/Inventory/InventoryService.php' => 1,
    'administrator/src/Service/Maintenance/FactoryReset.php' => 2,
    'administrator/src/Service/Maintenance/MaintenanceAudit.php' => 1,
    // The kept words of a refund in the record's English, the answer to a plugin's call, and what a plugin's list lacks.
    'administrator/src/Service/Order/PaymentLedger.php' => 3,
    // The tour files that could not be read, each with its exception.
    'administrator/src/Service/Tools/CoreToolProvider.php' => 1,
    // Its lines of the log, the same tour files, and the tables whose language copy failed.
    'script.php' => 4,
];

/**
 * Words a script reads with an English fallback that a page of ours does not register, because Joomla does.
 */
const JOOMLA_REGISTERS = [
    'PLG_SYSTEM_GUIDEDTOURS_NEXT' => 'Joomla\'s Guided Tours plugin registers its own words on every page with a tour',
];

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = is_dir(\dirname(__DIR__, 2) . '/administrator/src') ? \dirname(__DIR__, 2) : $docroot . '/administrator/components/com_alfa';
$installed = !is_dir($component . '/administrator/src');

/**
 * A file as the repository keeps it, read where this copy keeps it (the repository, or an installed site).
 */
$read = static function (string $file) use ($component, $docroot, $installed): string {
    if (!$installed) {
        return is_file($component . '/' . $file) ? (string) file_get_contents($component . '/' . $file) : '';
    }

    $place = match (true) {
        str_starts_with($file, 'media/') => $docroot . '/media/com_alfa/' . substr($file, \strlen('media/')),
        str_starts_with($file, 'administrator/languages/') => $docroot . '/administrator/language/' . substr($file, \strlen('administrator/languages/')),
        str_starts_with($file, 'administrator/') => $component . '/' . substr($file, \strlen('administrator/')),
        str_starts_with($file, 'api/') => $docroot . '/api/components/com_alfa/' . substr($file, \strlen('api/')),
        default => $component . '/' . $file,
    };

    return is_file($place) ? (string) file_get_contents($place) : '';
};

$pass = 0;
$fail = 0;

$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "The administrator says what a person reads in words of the site's language\n" . str_repeat('=', 70) . "\n";

$ini = $read('administrator/languages/en-GB/com_alfa.ini');
$hasWord = static fn (string $key): bool => preg_match('/^' . preg_quote($key, '/') . '\s*=\s*"[^"]+"/m', $ini) === 1;

// ── V1 ──────────────────────────────────────────────────────────────────────
echo "V1 the orders list\n";
$list = $read('media/js/admin/orders-list.js');
$page = $read('administrator/tmpl/orders/default.php');
$listWords = ['COM_ALFA_ORDERS_STATUS_SAVED', 'COM_ALFA_ORDERS_STATUS_NOT_SAVED', 'COM_ALFA_ORDERS_STATUS_NO_ANSWER', 'COM_ALFA_ORDERS_REFRESH_FAILED'];
$check('[V1] ★ the status change and the refresh say each sentence with a word, in en-GB and registered by the orders page', array_values(array_filter(
    $listWords,
    static fn (string $key): bool => !str_contains($list, "'{$key}'") || !$hasWord($key) || !str_contains($page, "Text::script('{$key}');"),
)), []);
$check('[V1] ★ it reads the answer whatever its status, says one it cannot read in words (never the server\'s own text), and says no answer at all', [
    str_contains($list, '.then(Alfa.refusal.read, function () { return null; })'),
    str_contains($list, 'cleanMsg'),
    str_contains($list, "JSON.parse(raw.text)"),
], [true, false, false]);
$check('[V1] the saved notice fills its word: Order #%1$s is now %2$s.', [
    preg_match('/^COM_ALFA_ORDERS_STATUS_SAVED="Order #%1\$s is now %2\$s\."$/m', $ini),
    str_contains($list, "return sentence.split('%' + (index + 1) + '\$s').join(String(value));"),
], [1, true]);

// ── V2 ──────────────────────────────────────────────────────────────────────
echo "V2 the sweep\n";
$left = [];

foreach (FOUND as [$file, $gone, $instead]) {
    $source = $read($file);

    if ($source === '' || str_contains($source, $gone) || !str_contains($source, $instead)) {
        $left[] = $file . ': ' . $gone;
    }
}

$check('[V2] ★ each English sentence the sweep found is gone, its word in its place (' . \count(FOUND) . ')', $left, []);

// ── V3 ──────────────────────────────────────────────────────────────────────
echo "V3 the scripts\n";
$scripts = [];

foreach (glob(($installed ? $docroot . '/media/com_alfa' : $component . '/media') . '/js/admin/*.js') ?: [] as $file) {
    if (!str_ends_with($file, '.min.js')) {
        $scripts['media/js/admin/' . basename($file)] = (string) file_get_contents($file);
    }
}

$adminRoot = $installed ? $component : $component . '/administrator';
$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($adminRoot, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS));

foreach ($walk as $file) {
    $path = (string) $file;

    if (!str_ends_with($path, '.php') || str_contains($path, '/tests/')) {
        continue;
    }

    if (preg_match_all('~<script\b[^>]*>(.*?)</script>~s', (string) file_get_contents($path), $blocks) > 0) {
        $scripts['administrator/' . ltrim(substr($path, \strlen($adminRoot)), '/')] = implode("\n", $blocks[1]);
    }
}

// The places a script makes its own error with the site's words and shows that error's message: file => count.
$ownErrors = ['media/js/admin/inline-edit.js' => 1];
$english = [];

foreach ($scripts as $file => $code) {
    // Comments out, so a comment's example is not read as code.
    $code = (string) preg_replace_callback('~/\*.*?\*/~s', static fn (array $m): string => (string) preg_replace('~[^\n]~', ' ', $m[0]), $code);
    $code = (string) preg_replace('~(?<![:\'"\\\\])//[^\n]*~', '', $code);
    $kinds = [
        'an English message given to a notice or dialog' => '~Alfa\.(?:notify|alert|confirm|prompt|refused)\(\s*([\'"`])[A-Za-z][^\'"`]*\1~',
        'an English fallback after a message' => '~\|\|\s*([\'"`])[A-Z][a-z]+(?:\s+[a-z]+)+[^\'"`]*\1~',
        'English written into the page' => '~(?:textContent|innerText|innerHTML)\s*\+?=\s*([\'"`])(?:<[^>]+>)?[A-Z][a-z]+\s+[a-z][^\'"`]*\1~',
    ];

    foreach ($kinds as $kind => $pattern) {
        if (preg_match_all($pattern, $code, $found) > 0) {
            foreach ($found[0] as $text) {
                $english[] = "{$file}: {$kind}: {$text}";
            }
        }
    }

    $caught = preg_match_all('~\.catch\(\s*(?:function\s*)?\(?\s*(\w+)\s*\)?\s*(?:=>)?\s*\{?[^{}]*?\b\1\.message~', $code, $found);

    if ($caught !== ($ownErrors[$file] ?? 0)) {
        $english[] = "{$file}: a caught error's own message shown {$caught} time(s), " . ($ownErrors[$file] ?? 0) . ' made with the site\'s words';
    }
}

$check('[V3] ★ no administrator script shows English of its own (' . \count($scripts) . ' scripts read)', $english, []);

$inline = $read('media/js/admin/inline-edit.js');
$check('[V3] quick edit makes its errors with the site\'s words: an answer it cannot read, or none, says the unreadable answer\'s sentence', [
    substr_count($inline, ".then(function (r) { return r.json(); })\n            // An answer that cannot be read, or none at all: said in the site's words, never the browser's.\n            .catch(function () { return null; })"),
    str_contains($inline, "text(res ? 'COM_ALFA_INLINE_LOAD_FAILED' : 'COM_ALFA_ANSWER_UNREADABLE', '')"),
], [2, true]);

// ── V4 ──────────────────────────────────────────────────────────────────────
echo "V4 the controllers\n";
$sentences = [];
$controllers = glob(($installed ? $component : $component . '/administrator') . '/src/Controller/{*,Traits/*}.php', GLOB_BRACE) ?: [];

foreach ($controllers as $file) {
    $tokens = token_get_all((string) file_get_contents($file));
    $before = '';

    foreach ($tokens as $token) {
        // A comment is no part of a statement.
        if (\is_array($token) && \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $text = \is_array($token) ? $token[1] : $token;

        if (\is_array($token) && \in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
            // The words, without markup: whole tags, and the pieces of a tag a heredoc's value cut (a page's HTML).
            $plain = $token[0] === T_CONSTANT_ENCAPSED_STRING ? substr($text, 1, -1) : $text;
            $plain = trim((string) preg_replace(['~<[^>]*>~', '~^[^<>]*>~', '~<[^<>]*$~'], ' ', $plain));
            // A sentence: two words or more, or one that ends in a full stop. A log line, a query or a header is no one's.
            $sentence = preg_match('~[A-Za-z]{2,} [A-Za-z]{2,}~', $plain) === 1 || preg_match('~^[A-Z][a-z]+.*\.$~', $plain) === 1;
            // The statement the sentence is in, from its start: a sentence built of pieces is judged as one, and a log
            // line's is the log's however long it is.
            $statement = (string) preg_replace('~^.*[;{}]~s', '', $before) . $text;
            $nobodys = preg_match('~^\s*Log::add\(~', $statement) === 1
                || preg_match('~(Log::add\(|entry:\s*|->where\(|->select\(|->order\(|quoteName\(|setHeader\(|status:\s*)[^;]*$~', substr($before, -240)) === 1;

            if ($sentence && !$nobodys && preg_match('~^[A-Z0-9_]+$~', $plain) !== 1) {
                $name = basename($file);
                $unseen = array_filter(array_keys(UNSEEN[$name] ?? []), static fn (string $start): bool => str_contains($statement, $start));

                if ($unseen === []) {
                    $sentences[] = $name . ': ' . substr($text, 0, 90);
                }
            }
        }

        $before = substr($before . $text, -2000);
    }
}

$check('[V4] ★ no controller answers, refuses or throws to the screen an English sentence of its own (' . \count($controllers) . ' controllers read)', $sentences, []);
echo '        (unseen by any person, with why: ' . implode('; ', array_map(
    static fn (string $name, array $why): string => $name . ' ' . implode(', ', array_map(static fn (string $start, string $reason): string => "{$start}: {$reason}", array_keys($why), $why)),
    array_keys(UNSEEN),
    UNSEEN,
)) . ")\n";

// ── V5 ──────────────────────────────────────────────────────────────────────
echo "V5 the words\n";
$used = [
    'COM_ALFA_ORDERS_STATUS_SAVED', 'COM_ALFA_ORDERS_STATUS_NOT_SAVED', 'COM_ALFA_ORDERS_STATUS_NO_ANSWER', 'COM_ALFA_ORDERS_REFRESH_FAILED',
    'COM_ALFA_ANSWER_UNREADABLE', 'COM_ALFA_INLINE_LOAD_FAILED', 'COM_ALFA_LOADING',
    'COM_ALFA_MEDIA_REQUEST_INCOMPLETE', 'COM_ALFA_MEDIA_URL_INVALID', 'COM_ALFA_MEDIA_URL_NOT_WEB', 'COM_ALFA_MEDIA_URL_STATUS', 'COM_ALFA_MEDIA_URL_UNREACHABLE',
    'COM_ALFA_DOCUMENTS_NOT_FOUND', 'COM_ALFA_ITEMFIELD_NOT_FOUND',
];
$check('[V5] every word used exists in en-GB', array_values(array_filter($used, static fn (string $key): bool => !$hasWord($key))), []);

$dispatcher = $read('administrator/src/Dispatcher/Dispatcher.php');
$check('[V5] the loader\'s name and the unreadable answer\'s sentence are on every Alfa administrator page', [
    str_contains($dispatcher, "Text::script('COM_ALFA_ANSWER_UNREADABLE');"),
    str_contains($dispatcher, "Text::script('COM_ALFA_LOADING');"),
], [true, true]);

// Every Text::script of ours, by key.
$registered = [];
$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($adminRoot, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS));

foreach ($walk as $file) {
    if (str_ends_with((string) $file, '.php') && preg_match_all('~Text::script\(\s*\'([A-Z0-9_]+)\'~', (string) file_get_contents((string) $file), $keys) > 0) {
        $registered += array_fill_keys($keys[1], true);
    }
}

// Dialogs::strings() registers its words from a list.
if (preg_match_all("~'(COM_ALFA_DIALOG_[A-Z0-9_]+|J[A-Z]+)'~", $read('administrator/src/Helper/Dialogs.php'), $keys) > 0) {
    $registered += array_fill_keys($keys[1], true);
}

// TourHelper registers its words from a list.
if (preg_match_all("~'(COM_ALFA_TOUR_[A-Z0-9_]+)'~", $read('administrator/src/Helper/TourHelper.php'), $keys) > 0) {
    $registered += array_fill_keys($keys[1], true);
}

$unregistered = [];

foreach ($scripts as $file => $code) {
    if (preg_match_all("~(?:Text\._|\btext|getText)\(\s*'([A-Z0-9_]+)'\s*,\s*'[^']+'~", $code, $keys) > 0) {
        foreach ($keys[1] as $key) {
            if (!isset($registered[$key]) && !isset(JOOMLA_REGISTERS[$key])) {
                $unregistered[] = "{$file}: {$key}";
            }
        }
    }
}

$check('[V5] every word a script reads with an English fallback is registered by a page of ours, or by Joomla', array_values(array_unique($unregistered)), []);

// ── V6 ──────────────────────────────────────────────────────────────────────
echo "V6 the ledgers and the documents\n";

/**
 * The English sentences of a class: [the method or constant it is in, its words]. Left out: a query, a line or a label of
 * the log, the detail a refusal gives the log beside what staff read, and an exception that names a programming error.
 *
 * @return list<array{0: string, 1: string}>
 */
$sentencesOf = static function (string $code): array {
    $tokens = array_values(array_filter(token_get_all($code), static fn (array|string $token): bool => !\is_array($token) || !\in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)));
    $text = static fn (array|string $token): string => \is_array($token) ? $token[1] : $token;
    $within = '';
    $start = 0;
    $quoted = false;
    $found = [];

    foreach ($tokens as $at => $token) {
        if ($token === '"') {
            $quoted = !$quoted;
        } elseif (!$quoted && \in_array($token, [';', '{', '}'], true)) {
            $start = $at + 1;
        } elseif (\is_array($token) && $token[0] === T_FUNCTION && \is_array($tokens[$at + 1] ?? null) && $tokens[$at + 1][0] === T_STRING) {
            $within = $tokens[$at + 1][1];
        } elseif (\is_array($token) && $token[0] === T_CONST) {
            // A constant with or without a type: its name stands before the "=".
            for ($name = $at + 1; isset($tokens[$name + 1]) && $tokens[$name + 1] !== '='; $name++);
            $within = $text($tokens[$name]);
        }

        if (!\is_array($token) || !\in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
            continue;
        }

        $words = trim(strip_tags($token[0] === T_CONSTANT_ENCAPSED_STRING ? substr($token[1], 1, -1) : $token[1]));

        if (preg_match('~[A-Za-z]{2,} [A-Za-z]{2,}|^; [a-z]~', $words) !== 1
            || preg_match('~\b(SELECT|JOIN|WHERE|FROM|AND|GROUP BY|ORDER BY|UPDATE|AS|LOCK|NOT IN|IS NULL|IS NOT NULL|CASE WHEN|COLLATE|SET SESSION)\b~', $words) === 1) {
            continue;
        }

        // The statement the words are in: what stands before them, and what follows.
        $before = implode(' ', array_map($text, \array_slice($tokens, $start, $at - $start)));
        $after = '';

        for ($next = $at + 1, $in = $quoted; isset($tokens[$next]) && ($in || !\in_array($tokens[$next], [';', '{', '}'], true)); $next++) {
            $in = $tokens[$next] === '"' ? !$in : $in;
            $after .= ' ' . $text($tokens[$next]);
        }

        // The argument or the key the words are given to: the last one named before them.
        preg_match_all('~(?<![:\w])(\w+) : (?!:)|\'(\w+)\' =>~', $before . ' ', $names, PREG_SET_ORDER);
        $name = $names === [] ? '' : (end($names)[2] ?? end($names)[1]);
        $logged = preg_match('~\bLog :: add \(~', $before) === 1 || \in_array($name, ['entry', 'detail', 'log', 'label'], true)
            || ($name === 'message' && preg_match('~\b(shown|key) :|\'key\' =>~', $before . $after) === 1);
        $programming = preg_match('~throw new \\\\?(InvalidArgumentException|LogicException|ValueException) \(~', $before) === 1;

        if (!$logged && !$programming) {
            $found[] = [$within, $words];
        }
    }

    return $found;
};

$unlisted = [];
$met = [];

foreach (REFUSERS as $file) {
    $left = array_merge(...array_map(static fn (array $files): array => $files[basename($file)] ?? [], array_values(LEFT_IN_ENGLISH)));

    foreach ($sentencesOf($read($file)) as [$within, $words]) {
        $entry = array_values(array_filter($left, static fn (string $listed): bool => $listed === $within || (str_starts_with($listed, $within . ': ') && str_starts_with($words, substr($listed, \strlen($within) + 2)))))[0] ?? null;

        if ($entry === null) {
            $unlisted[] = basename($file) . ' ' . $within . '(): ' . substr($words, 0, 90);
        } else {
            $met[basename($file)][$entry] = true;
        }
    }
}

$check('[V6] ★ the ledgers, the documents, an order\'s status changes and stock movements, and their REST answers refuse staff in words of the language file: no English sentence but those listed with why (' . \count(REFUSERS) . ' classes read)', $unlisted, []);
$gone = [];

foreach (LEFT_IN_ENGLISH as $files) {
    foreach ($files as $file => $listed) {
        foreach (array_diff($listed, array_keys($met[$file] ?? [])) as $entry) {
            $gone[] = $file . ' ' . $entry;
        }
    }
}

$check('[V6] every method and sentence listed as English on purpose is still there', $gone, []);
$reasons = array_filter(parse_ini_string($read('administrator/languages/en-GB/com_alfa.ini'), false, INI_SCANNER_RAW) ?: [], static fn (string $key): bool => str_starts_with($key, 'COM_ALFA_REFUSE_') && !\in_array($key, OWN_SENTENCE, true), ARRAY_FILTER_USE_KEY);
$check('[V6] a reason that is put into another sentence begins with a small letter and has no full stop at its end', [
    $reasons !== [],
    array_keys(array_filter($reasons, static fn (string $reason): bool => preg_match('~^"?[A-Z]|\.$~', $reason) === 1)),
], [true, []]);
echo '        (left in English, with why: ' . implode('; ', array_map(
    static fn (string $why, array $files): string => $why . ' (' . array_sum(array_map('count', $files)) . ')',
    array_keys(LEFT_IN_ENGLISH),
    LEFT_IN_ENGLISH,
)) . ")\n";

// ── V7 ──────────────────────────────────────────────────────────────────────
echo "V7 the words around a reason and a list\n";
$carriers = [];
$joined = [];
$spoken = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($adminRoot, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS)) as $file) {
    $path = 'administrator/' . ltrim(substr((string) $file, \strlen($adminRoot)), '/');

    if (str_ends_with($path, '.php') && !str_contains($path, '/tests/') && $path !== 'administrator/script.php') {
        $spoken[$path] = (string) file_get_contents((string) $file);
    }
}

// The installation script stands beside the administrator folder in the package and inside it once installed.
$spoken['script.php'] = $read('script.php');

foreach ($spoken as $path => $code) {
    if (preg_match_all("~StaffWords::carry\(\s*'([A-Z0-9_]+)'~", $code, $keys) > 0) {
        $carriers += array_fill_keys($keys[1], true);
    }

    $count = preg_match_all("~implode\(\s*'; '|separator: *'; '|\. '; '~", $code);

    if ($count > 0) {
        $joined[$path] = $count;
    }
}

ksort($joined);
$allowed = JOINED_IN_ENGLISH;
ksort($allowed);
$check('[V7] ★ every sentence that carries a reason ends with one full stop after it', [
    $carriers !== [],
    array_values(array_filter(array_keys($carriers), static fn (string $key): bool => preg_match('/^' . $key . '="[^"]*[^.]: %s\."$/m', $ini) !== 1)),
], [true, []]);
$check('[V7] ★ nothing a person reads is joined with a ";" of the code: a list of such items takes COM_ALFA_LIST_SEPARATOR', [$joined, $hasWord('COM_ALFA_LIST_SEPARATOR')], [$allowed, true]);

// ── V8 ──────────────────────────────────────────────────────────────────────
echo "V8 the places of the Options\n";
$texts = parse_ini_string($read('administrator/languages/en-GB/com_alfa.ini'), false, INI_SCANNER_RAW) ?: [];
$said = static fn (SimpleXMLElement $set): string => (string) ($texts[(string) $set['label']] ?? $set['label']);
$places = [];

foreach (simplexml_load_string($read('administrator/config.xml')) ?: [] as $tab) {
    $places[$said($tab)] = array_map($said, iterator_to_array($tab->fieldset ?? [], false));
}

$sent = 0;
$nowhere = [];

foreach ($texts as $key => $words) {
    preg_match_all('~Options > ([^.;:"]+)~', (string) $words, $found);

    foreach ($found[1] as $place) {
        $sent++;
        [$tab, $group] = explode(' > ', $place, 3) + [1 => null];
        $begins = static fn (string $part): Closure => static fn (string $label): bool => str_starts_with($part, $label);
        $tabs = array_filter(array_keys($places), $begins($tab));

        if ($tabs === [] || ($group !== null && array_filter(array_merge(...array_map(static fn (string $name): array => $places[$name], $tabs)), $begins($group)) === [])) {
            $nowhere[] = $key . ': Options > ' . $place;
        }
    }
}

$check('[V8] a text that sends staff to the Options names a tab they have, and a group of that tab (' . $sent . ' places)', [\count($places) > 5, $sent > 5, $nowhere], [true, true, []]);

echo "\nvisible english: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
