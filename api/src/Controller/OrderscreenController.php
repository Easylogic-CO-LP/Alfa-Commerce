<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\WorkState;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentWords;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderDocumentIssue;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderMailActions;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Throwable;

/**
 * The order screen's small buttons over REST, each by the code the button runs and asking what it asks: Send payment
 * link, the Status e-mail card's Send again, and a waiting credit note's Pay in. An order's internal note is read in its
 * answer (GET v1/alfa/orders/{id}, note) and written by its update (PATCH, note), as the order screen shows and saves
 * it.
 *
 * @since  3.0.0
 */
class OrderscreenController extends OrdersController
{
    /**
     * What each task asks: Orders: Edit, as the order screen's buttons; the pay-in also Sales Documents: Create, as
     * issuing the note does.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'paymentLink', 'statusEmail' => ApiTaskAccess::asks($this->actionPermission(action: 'edit')),
            'payIn' => ApiTaskAccess::asks($this->actionPermission(action: 'edit'), AlfaHelper::permissionName(section: 'documents', action: 'create')),
            default => parent::taskAccess($task),
        };
    }

    /**
     * POST v1/alfa/orders/:id/payment-link: the payments panel's Send payment link
     * (OrderMailActions::sendPaymentLink()). The order must be one its customer may pay again; refused 409 with the
     * screen's sentence otherwise. Answers the order's id, the outcome (sent, or unknown when the mail server did not
     * answer and it may have been delivered) and the address, meta.message the screen's sentence. Not sent: 409 with
     * the screen's sentence when the site's mail is off or the order has no customer e-mail address, 502 with the mail
     * server's words when it refused it, 500 when the shop's own work stopped it, the reason in the log.
     *
     * @return static
     *
     * @throws Save When it was not sent (409, 502 or 500).
     *
     * @since  3.0.0
     */
    public function paymentLink()
    {
        $orderId = $this->requireOrder();
        // Read before the e-mail, which loads the order's language over the request's.
        $said = OrderMailActions::paymentLinkSentences();

        $sent = $this->attempt(
            work: fn (): array => OrderMailActions::sendPaymentLink(orderId: $orderId, actor: $this->app->getIdentity()),
            what: 'Order #' . $orderId . ': the payment link was not sent over REST',
            refusal: static function (Throwable $e) use ($said): ?Save {
                $words = $e instanceof RefusedException ? '' : DocumentWords::refused($e);

                return $words === '' ? null : new Save(sprintf($said[EmailService::OUTCOME_FAILED], $words), Refusal::CONFLICT, $e);
            },
            category: 'com_alfa.orderemail',
        );

        if ($sent['outcome'] === EmailService::OUTCOME_MAIL_OFF) {
            return $this->refuse(refusals: [new Refusal(code: 'mail_off', sentence: $said[EmailService::OUTCOME_MAIL_OFF], status: Refusal::CONFLICT)]);
        }

        if ($sent['outcome'] !== EmailService::OUTCOME_SENT && $sent['outcome'] !== EmailService::OUTCOME_UNKNOWN) {
            if ($sent['recipient'] === '') {
                return $this->refuse(refusals: [new Refusal(code: 'no_address', sentence: $said['no_address'], status: Refusal::CONFLICT)]);
            }

            throw $sent['in_shop']
                ? new Save(sprintf($said[EmailService::OUTCOME_FAILED], $said['log'] . '.'), 500)
                : new Save(sprintf($said[EmailService::OUTCOME_FAILED], $sent['error']), 502);
        }

        $this->app->getDocument()->addMeta('message', sprintf($said[$sent['outcome']], $sent['recipient']));

        return $this->answer(data: ['id' => $orderId, 'outcome' => $sent['outcome'], 'recipient' => $sent['recipient']]);
    }

    /**
     * POST v1/alfa/orders/:id/status-email {"note"?}: the Status e-mail card's Send again
     * (OrderMailActions::resendStatusEmail()): the e-mail of the order's current status, to its customer and to the
     * staff the status tells, with the note after its opening text. 201 with the task that sends it (Location names it):
     * its state (done, failed or held with its failure, pending while a lock holds it), the status and the address;
     * meta.message the screen's sentence. An order with no customer e-mail address is sent to the staff alone, with a
     * warning (no_address) in meta.warnings, as the card warns. Refused: a note that is not text (422 at /note).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function statusEmail()
    {
        $orderId = $this->requireOrder();
        // The note is optional: a request with no body sends the e-mail without one.
        $body = trim((string) $this->input->json->getRaw()) === '' ? [] : $this->bodyObject(example: '{"note": "Your parcel leaves today."}');
        $warnings = $this->unknownKeys(body: $body, keys: ['note'], what: 'a status e-mail');

        if (\array_key_exists('note', $body) && !\is_string($body['note']) && $body['note'] !== null) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'note: send text, or leave it out.', pointer: '/note')]);
        }

        $sent = $this->attempt(
            work: fn (): array => OrderMailActions::resendStatusEmail(orderId: $orderId, posted: ['note' => (string) ($body['note'] ?? '')], actor: $this->app->getIdentity()),
            what: 'Order #' . $orderId . ': the status e-mail was not sent again over REST',
            category: 'com_alfa.orderemail',
        );

        if ($sent['recipient'] === '') {
            $warnings[] = ['code' => 'no_address', 'title' => Text::_('COM_ALFA_ORDER_STATUS_EMAIL_NO_ADDRESS'), 'pointer' => ''];
        }

        $state = $sent['state'];
        $this->app->getDocument()->addMeta('message', match ($state) {
            WorkState::Done => Text::sprintf('COM_ALFA_ORDER_STATUS_EMAIL_SENT', $sent['status'], $sent['recipient']),
            WorkState::Failed, WorkState::Held => Text::sprintf('COM_ALFA_ORDER_STATUS_EMAIL_NOT_SENT', $sent['status'], $sent['failure'], $sent['task']),
            default => Text::sprintf('COM_ALFA_ORDER_STATUS_EMAIL_PENDING', $sent['status'], $sent['task']),
        });
        $this->answer(data: [
            'id' => $orderId,
            'task_id' => $sent['task'],
            'state' => ($state ?? WorkState::Waiting)->value,
            'failure' => $sent['failure'] !== '' ? $sent['failure'] : null,
            'status' => $sent['status'],
            'recipient' => $sent['recipient'],
        ], warnings: $warnings);
        $this->acceptedFor(job: $sent['task'], status: 201);

        return $this;
    }

    /**
     * POST v1/alfa/orders/:id/documents/:documentId/pay-in: a waiting credit note's Pay in on the Documents panel: the
     * note of the order issued to customer credit, paid into the customer's credit account by the ledger, under its
     * locks (OrderDocumentIssue::payIn()). Answers the order and meta.credit_pay_in (paid_in with balance_after, or
     * already_paid_in), meta.message the screen's sentence. Refused 409 with the screen's sentence: a note that is not
     * such a note of the order, a pay-in that did not land (the note still waits) or a note that no longer stands.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function payIn()
    {
        $orderId = $this->requireOrder();

        try {
            $document = OrderDocumentIssue::waitingCreditNote(orderId: $orderId, documentId: $this->routeId(name: 'documentId'));
        } catch (RefusedException $e) {
            return $this->refuse(refusals: [$e->refusal]);
        }

        $payIn = OrderDocumentIssue::payIn(document: $document);
        [$sentence] = OrderDocumentIssue::payInSaid(payIn: $payIn, document: $document, html: false);

        if ($payIn->state !== OrderDocumentIssue::PAID_IN && $payIn->state !== OrderDocumentIssue::ALREADY_PAID_IN) {
            return $this->refuse(refusals: [new Refusal(code: (string) $payIn->state, sentence: $sentence, status: Refusal::CONFLICT)]);
        }

        $this->displayItem($orderId);
        $answer = $this->app->getDocument();
        $answer->addMeta('credit_pay_in', [
            'state' => $payIn->state,
            'balance_after' => $payIn->entry !== null ? PublishedDecimal::decimal((string) $payIn->entry->balance_after) : null,
        ]);
        $answer->addMeta('message', $sentence);

        return $this;
    }

    /**
     * The order the route names; 404 when there is none.
     *
     * @throws ResourceNotFound When there is none (404).
     *
     * @since  3.0.0
     */
    private function requireOrder(): int
    {
        $orderId = $this->routeId(name: 'id');
        $db = Factory::getContainer()->get('DatabaseDriver');

        if ($orderId <= 0 || (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_orders') . ' WHERE ' . $db->quoteName('id') . ' = ' . $orderId)->loadResult() === 0) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $orderId;
    }
}
