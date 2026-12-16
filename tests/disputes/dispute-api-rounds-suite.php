<?php

/**
 * A decided card dispute opens a new round only when asked, over the REST API as on the order screen; and a change made
 * on the screen keeps the currency the dispute was stated in.
 *
 * [R1] evidence on a lost dispute without "reopen" is refused (422 on /reopen), the record as it was; "reopen" that
 *      is not true or false is refused; with "reopen": true the evidence opens round 2 under review
 * [R2] "reopen" on a dispute that is not decided is refused; evidence without it is marked as before
 * [R3] the screen's Record form is prefilled with the order's currency, its Change form with the amount and currency
 *      the record states; a change of the reason through the Change form keeps a dispute stated in another currency
 *      as stated, never restated in the order's
 * [R4] a refused dispute answers over REST with a sentence of the language file and its code in meta; the same refusal
 *      on the order screen is the reason that follows "Nothing was saved:"
 * [R5] a provider's word that is refused: its notice keeps the reason as a key of the language file with its values, so
 *      each reader has it in his own language
 *
 * Fixtures: the disputes kit's (DisputeKit.php) paid orders of the run's own, on a run of the suite's own tables
 * (harness IsolatedRun, word zdar): the orders, the disputes and every request's writes are rows of the run, dropped
 * with it; the census reads the shop's tables on their own prefix, and no statement of the run may name one.
 *
 * Run where the disputes suites run (tests/disputes, with DisputeKit.php and the harness's ApiCall.php), as the site
 * user, from the site's root:
 *
 *   php administrator/components/com_alfa/tests/disputes/dispute-api-rounds-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

require_once __DIR__ . '/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';

use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Model\DisputeModel;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeVerdict;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Joomla\CMS\Factory;

$k = new DisputeKit('dispute-api-rounds', run: 'zdar');
$code = $k->code();
$other = $code === 'USD' ? 'EUR' : 'USD';
$api = ApiCall::open($k->db, (string) Factory::getApplication()->get('secret'));
$call = static fn (string $method, string $path, ?array $body = null): array => $api->request($method, $path, $body, raw: true);
$error = static fn (array $answer): array => [
    (int) $answer['status'],
    (string) ($answer['json']['errors'][0]['title'] ?? ''),
    (string) ($answer['json']['errors'][0]['source']['pointer'] ?? ''),
];
$block = static fn (array $answer): array => (array) ($answer['json']['data']['attributes']['disputes'] ?? []);
// A record the API did not make reads as none: the arm fails beside the answers' statuses instead of stopping the run.
$state = static fn (?array $record): array => $record === null ? [] : [(string) $record['state'], (int) $record['stage'], $record['evidence_sent_at']];

// [R1]
[$o1, $p1] = $k->paidOrder();
$recorded = $call('POST', "v1/alfa/orders/{$o1}/payments/{$p1}/disputes", ['state' => 'open', 'amount' => '10.00']);
$id1 = (int) ($block($recorded)[0]['id'] ?? 0);
$lost = $call('POST', "v1/alfa/orders/{$o1}/disputes/{$id1}/close", ['outcome' => 'lost', 'amount' => '10.00']);
$before = $state($k->record($id1));
$plain = $error($call('POST', "v1/alfa/orders/{$o1}/disputes/{$id1}/evidence", ['sent_at' => '2026-11-30 10:00:00']));
$unchanged = $state($k->record($id1));
$notBool = $error($call('POST', "v1/alfa/orders/{$o1}/disputes/{$id1}/evidence", ['reopen' => 'yes']));
$asked = $call('POST', "v1/alfa/orders/{$o1}/disputes/{$id1}/evidence", ['sent_at' => '2026-11-30 10:00:00', 'reopen' => true]);
$k->check('[R1] evidence on a lost dispute needs "reopen": refused without it (the record as it was) and when it is not true or false; with it, round 2 under review', [
    [(int) $recorded['status'], (int) $lost['status']], $before, $plain, $unchanged, $notBool,
    (int) $asked['status'], [($block($asked)[0]['state'] ?? null), ($block($asked)[0]['stage'] ?? null), ($block($asked)[0]['evidence_sent_at'] ?? null)],
], [
    [200, 200], ['lost', 1, null],
    [422, 'reopen: dispute #' . $id1 . ' is lost: evidence on a decided case opens a new round; send "reopen": true, or reopen it first', '/reopen'],
    ['lost', 1, null],
    [422, 'reopen: true or false', '/reopen'],
    200, ['under_review', 2, '2026-11-30 10:00:00'],
]);

// [R2]
[$o2, $p2] = $k->paidOrder();
$id2 = (int) ($block($call('POST', "v1/alfa/orders/{$o2}/payments/{$p2}/disputes", ['state' => 'open', 'amount' => '10.00']))[0]['id'] ?? 0);
$reopenOpen = $error($call('POST', "v1/alfa/orders/{$o2}/disputes/{$id2}/evidence", ['reopen' => true]));
$marked = $call('POST', "v1/alfa/orders/{$o2}/disputes/{$id2}/evidence", ['sent_at' => '2026-11-30 11:00:00', 'reopen' => false]);
$k->check('[R2] "reopen" on a dispute that is not decided is refused; evidence without it is marked as before', [
    $reopenOpen, (int) $marked['status'], [($block($marked)[0]['state'] ?? null), ($block($marked)[0]['stage'] ?? null)],
], [
    [422, 'reopen: dispute #' . $id2 . ' is not decided yet (Open); only a dispute that was won or lost opens again', '/reopen'],
    200, ['under_review', 1],
]);

// [R3]
[$o3, $p3] = $k->paidOrder();
$recorded3 = $call('POST', "v1/alfa/orders/{$o3}/payments/{$p3}/disputes", ['state' => 'open', 'amount' => '30.00', 'currency' => $other, 'reason' => 'not_received']);
$id3 = (int) ($block($recorded3)[0]['id'] ?? 0);

// The forms are drawn from the record: without one there is nothing to judge, so the arm says why and the run ends.
if ($id3 <= 0) {
    $k->check('[R3] the dispute stated in another currency is recorded', $error($recorded3), [200, '', '']);
    $k->finish();
}

$model = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()->createModel('Dispute', 'Administrator', ['ignore_request' => true]);
$payment = PaymentLedger::get($p3);
$dispute = (object) $k->record($id3);
$recordForm = $model->getForm(['act' => 'record', 'payment' => $payment, 'dispute' => null]);
$changeForm = $model->getForm(['act' => 'change', 'payment' => $payment, 'dispute' => $dispute]);

// The Change form posted as staff would: what it shows, with another reason.
$posted = $changeForm->getData()->toArray();
$posted['reason_code'] = 'fraud';
$valid = $model->validate($changeForm, $posted);
$verdict = $valid === false ? null : $model->act(act: 'change', payment: $payment, dispute: $dispute, values: $valid, user: $k->super);
$after = $k->record($id3);
$k->check('[R3] Record is prefilled with the order\'s currency, Change with the stated amount and currency; a change of the reason keeps the dispute stated in its own currency', [
    $model instanceof DisputeModel,
    (string) $recordForm->getValue('currency'),
    [(string) $changeForm->getValue('amount'), (string) $changeForm->getValue('currency')],
    $verdict?->kind,
    [(string) $after['reason_code'], $k->money((string) $after['stated_amount'])->format(false), (string) $after['stated_currency'], $after['amount']],
], [
    true,
    $code,
    ['30', $other],
    'written',
    ['fraud', $k->money('30.00')->format(false), $other, null],
]);

// [R4]
$refused = static fn (array $answer): array => [...\array_slice($error($answer), 0, 2), (string) ($answer['json']['meta']['code'] ?? '')];
[$o4, $p4] = $k->paidOrder();
$path4 = "v1/alfa/orders/{$o4}";
$tooMuch = $refused($call('POST', "{$path4}/payments/{$p4}/disputes", ['state' => 'open', 'amount' => '150.00']));
$id4 = (int) ($block($call('POST', "{$path4}/payments/{$p4}/disputes", ['state' => 'open', 'amount' => '10.00']))[0]['id'] ?? 0);
$asInquiry = $refused($call('POST', "{$path4}/disputes/{$id4}/close", ['outcome' => 'inquiry_ended']));
$payment4 = PaymentLedger::get($p4);
$act4 = static function (string $act, array $values) use ($model, $k, $payment4, $id4): array {
    $verdict = $model->act(act: $act, payment: $payment4, dispute: (object) $k->record($id4), values: $values, user: $k->super);

    return [$verdict->code, $verdict->message];
};
$zero = $act4('change', ['amount' => '0', 'currency' => $code, 'reason_code' => 'other']);
$again = $act4('reopen', []);
$shut = (int) $call('POST', "{$path4}/disputes/{$id4}/close", ['outcome' => 'in_error'])['status'];
$afterClose = $refused($call('POST', "{$path4}/disputes/{$id4}/close", ['outcome' => 'won']));
$k->check('[R4] a refused dispute says why in words of the language file: over REST a sentence of its own with the code in meta, on the screen the reason that follows "Nothing was saved:"', [
    $tooMuch, $asInquiry, $zero, $again, $shut, $afterClose,
], [
    [409, 'The disputed amount ' . $k->money('150.00')->format() . ' is more than payment #' . $p4 . ' (' . $k->money('100.00')->format() . ').', 'dispute_amount'],
    [409, 'Dispute #' . $id4 . ' is not an inquiry (Open), so it cannot be closed as an inquiry that ended.', 'dispute_transition'],
    ['dispute_amount', 'the disputed amount must be a number greater than zero, not "0.00"'],
    ['dispute_transition', 'dispute #' . $id4 . ' is not decided yet (Open); only a dispute that was won or lost opens again'],
    200,
    [409, 'Dispute #' . $id4 . ' is closed and does not change; a later dispute of the same payment is recorded as a new one.', 'dispute_closed'],
]);

// [R5]
[$o5, $p5] = $k->paidOrder();
$word = 'dp_zdar_' . $o5;
$hand = DisputeLedger::for(paymentId: $p5, reference: '', writer: $k->staff())->open()->reference(reference: $word)->amount(amount: '10.00', currency: $code)->save();
DisputeLedger::load(disputeId: $hand->disputeId, writer: $k->staff())->closed(why: DisputeLedger::CLOSED_IN_ERROR)->save();
$late = $k->gateway()->word($p5, $word)->lost()->amount(amount: '10.00', currency: $code)->save();
$kept = $k->db->setQuery("SELECT message_key, text_args FROM `{$k->p}alfa_notifications` WHERE dedup_key LIKE " . $k->db->quote(DisputeLedger::NOTICE_PREFIX . 'refused.' . $p5 . '.%'))->loadAssoc() ?: [];
$k->check('[R5] a provider\'s word that is refused: the notice keeps the reason as a key with its values, and it reads the same as the verdict', [
    [$late->kind, $late->code, $late->message],
    $kept['message_key'] ?? null,
    json_decode((string) ($kept['text_args'] ?? ''), true)['message'] ?? null,
], [
    [DisputeVerdict::REFUSED, DisputeVerdict::CODE_CLOSED, StaffWords::of('COM_ALFA_REFUSE_DISPUTE_CLOSED', $hand->disputeId)],
    'COM_ALFA_NOTIFY_DISPUTE_REFUSED_MSG',
    ['standard', $word, $p5, $o5, ['k' => 'COM_ALFA_REFUSE_DISPUTE_CLOSED', 'a' => [$hand->disputeId]]],
]);

$k->finish();
