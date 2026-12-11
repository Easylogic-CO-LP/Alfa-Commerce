<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Document\CorrectionStrategies;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentRenderer;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderDocumentIssue;
use Alfa\Component\Alfa\Administrator\Service\Document\PdfLibraryMissingException;
use Alfa\Component\Alfa\Administrator\Service\Document\PdfRenderer;
use Alfa\Component\Alfa\Administrator\Service\Document\VoidAndReplace;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\Database\ParameterType;
use RuntimeException;
use Throwable;

/**
 * The Documents controller
 *
 * @since  2.0.0
 */
class DocumentsController extends ApiController
{
    use HasApiGuards {
        taskActions as private crudTaskActions;
    }

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'documents';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'documents';

    /**
     * The tasks of a document and what each asks: reading asks view; voiding asks Change State, the
     * permission the administrator's void asks, since it changes the document's status and nothing else;
     * Void & Replace and its preview ask Replace, as the replacement modal does.
     *
     * @return array<string, list<string>>
     *
     * @since  2.3.0
     */
    protected function taskActions(): array
    {
        return [
            'void' => ['edit.state'],
            'pdf' => ['view'],
            'html' => ['view'],
            // Void & Replace and its preview ask what the replacement modal asks: Replace a document.
            'replacement' => [CorrectionStrategies::CAPABILITY_REPLACE],
            'replace' => [CorrectionStrategies::CAPABILITY_REPLACE],
        ] + $this->crudTaskActions();
    }

    /**
     * Documents list view amended to add filtering of data
     *
     * @return static A BaseController object to support chaining.
     *
     * @since  2.0.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        if (\array_key_exists('search', $apiFilterInfo)) {
            $this->modelState->set('filter.search', RequestScalar::member($apiFilterInfo, 'search', 'STRING', 'filter'));
        }

        if (\array_key_exists('doc_type', $apiFilterInfo)) {
            $this->modelState->set('filter.doc_type', RequestScalar::member($apiFilterInfo, 'doc_type', 'CMD', 'filter'));
        }

        if (\array_key_exists('status', $apiFilterInfo)) {
            $this->modelState->set('filter.status', RequestScalar::member($apiFilterInfo, 'status', 'INT', 'filter'));
        }

        if (\array_key_exists('id_order', $apiFilterInfo)) {
            $this->modelState->set('filter.id_order', RequestScalar::member($apiFilterInfo, 'id_order', 'INT', 'filter'));
        }

        // The window over the document's issue date, both bounds included; in UTC, against the issue instant,
        // a day being the UTC day.
        if (\array_key_exists('date_start', $apiFilterInfo)) {
            $this->modelState->set('filter.date_start', RequestScalar::member($apiFilterInfo, 'date_start', 'STRING', 'filter'));
        }

        if (\array_key_exists('date_end', $apiFilterInfo)) {
            $this->modelState->set('filter.date_end', RequestScalar::member($apiFilterInfo, 'date_end', 'STRING', 'filter'));
        }

        // Every date bound of the API is UTC: a bound without a zone is a UTC time, a day the UTC day; a bound
        // with Z or an offset keeps its own zone.
        $this->modelState->set('filter.date_zone', 'UTC');

        $apiListInfo = $this->input->get('list', [], 'array');

        if (\array_key_exists('ordering', $apiListInfo)) {
            $this->modelState->set('list.ordering', RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list'));
        }

        if (\array_key_exists('direction', $apiListInfo)) {
            $this->modelState->set('list.direction', RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list'));
        }

        return parent::displayList();
    }

    /**
     * Void an issued document.
     *
     * POST v1/alfa/documents/:id/void  {reason}
     *
     * A document is legally immutable, so this is the ONLY correction: the
     * row stays, its number stays drawn, and it is marked void with a reason.
     * Voiding refills the type's quantity pool, which means the goods become
     * issuable again.
     *
     * Gated on the edit.state permission ({@see self::taskActions()}), the same
     * one the administrator's void asks: it changes the document's status and
     * nothing else.
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function void()
    {
        $documentId = $this->routeInt('id');

        if ($documentId <= 0) {
            throw new ResourceNotFound('Document not found', 404);
        }

        $body = $this->body();
        $reason = trim((string) ($body['reason'] ?? ''));

        if ($reason === '') {
            throw RefusedException::invalid(code: 'invalid', sentence: 'reason is required to void a document', pointer: '/reason');
        }

        if (mb_strlen($reason) > 500) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'reason must be 500 characters or fewer', pointer: '/reason');
        }

        try {
            DocumentIssuer::void($documentId, $reason, (int) $this->app->getIdentity()->id);
        } catch (RuntimeException $e) {
            // A refusal the issuer can put in the operator's words is answered
            // in them; any other keeps the issuer's own.
            throw new Save(DocumentRefusedException::in($e)?->operatorText() ?? ErrorText::of($e), 409, $e);
        }

        return $this->displayItem($documentId);
    }

    /**
     * The replacement of a document, previewed, nothing changed: the Void & Replace modal.
     *
     * GET v1/alfa/documents/:id/replacement?buyer[buyer_name]=...
     *
     * VoidAndReplace::propose(), the modal's own proposal, with the buyer edits the query names over the document's
     * buyer (buyer_name, buyer_vat_number, buyer_tax_office, buyer_activity, buyer_email; a credit note's replacement
     * is made out to the buyer of what it corrects, and takes none). Answers available; when it is, the buyer, the
     * preview, the claims that survive and the fingerprint the replacement confirms; when not, the reason, its
     * sentence and its detail.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function replacement()
    {
        $documentId = (int) $this->requireDocument()->id;
        $edits = $this->input->get('buyer', [], 'array');
        $edits = \is_array($edits) && $edits !== [] ? array_map('strval', array_intersect_key($edits, array_flip(VoidAndReplace::EDITABLE_BUYER))) : null;
        $proposal = VoidAndReplace::propose($documentId, $this->app->getIdentity(), $edits);

        return $this->answer(data: [
            'id' => $documentId,
            'available' => (bool) $proposal->available,
            'reason' => $proposal->available ? null : (string) $proposal->reason,
            'sentence' => $proposal->available ? null : Text::_('COM_ALFA_CORRECTION_REASON_' . strtoupper((string) $proposal->reason)),
            'detail' => $proposal->available || (string) $proposal->detail === '' ? null : (string) $proposal->detail,
            'credit' => $proposal->source !== null && VoidAndReplace::isCredit($proposal->source),
            'buyer' => (object) (array) $proposal->buyer,
            'surviving' => $proposal->surviving ?? [],
            'preview' => $proposal->preview ?? null,
            'fingerprint' => $proposal->available ? (string) $proposal->fingerprint : null,
        ]);
    }

    /**
     * Void the document and issue its replacement: the Void & Replace modal's Replace.
     *
     * POST v1/alfa/documents/:id/replace {reason, fingerprint, buyer?: {buyer_name?, ...}}
     *
     * VoidAndReplace::execute(), with the check the modal hands it: the replacement of a credit note that was sent to
     * the customer's credit account goes there too, the account asked before it is numbered
     * (OrderDocumentIssue::accountTakesReplacement()), and it is paid in once the act is committed
     * (OrderDocumentIssue::payIn()). The replacement is issued only when its fingerprint is the preview's. A refusal
     * answers 409 in the operator's words, nothing changed; an external issuer answers 409 too. Answers the
     * replacement, with meta.credit_pay_in for a note paid in.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function replace()
    {
        $documentId = (int) $this->requireDocument()->id;

        if (!DocumentHelper::isIssuerEnabled()) {
            throw new Save(Text::_('COM_ALFA_DOCUMENTS_ISSUER_EXTERNAL_MSG'), 409);
        }

        $body = $this->bodyObject(example: '{"reason": "...", "fingerprint": "..."}');
        $refusals = [];

        foreach (array_keys($body) as $key) {
            if (!\in_array((string) $key, ['reason', 'fingerprint', 'buyer'], true)) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'not a field of this request; it takes reason, fingerprint, buyer.', pointer: '/' . $key);
            }
        }

        $reason = \is_string($body['reason'] ?? null) ? trim($body['reason']) : '';

        if ($reason === '') {
            $refusals[] = new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_DOCUMENTS_VOID_NEEDS_REASON'), pointer: '/reason');
        }

        if (!\is_string($body['fingerprint'] ?? null) || $body['fingerprint'] === '') {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send fingerprint, the one of the preview read at GET .../replacement.', pointer: '/fingerprint');
        }

        $buyer = $body['buyer'] ?? null;

        if ($buyer !== null) {
            if (!\is_array($buyer) || ($buyer !== [] && array_is_list($buyer))) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send buyer as an object of ' . implode(', ', VoidAndReplace::EDITABLE_BUYER) . '.', pointer: '/buyer');
            } else {
                foreach ($buyer as $key => $value) {
                    if (!\in_array((string) $key, VoidAndReplace::EDITABLE_BUYER, true) || !\is_string($value)) {
                        $refusals[] = new Refusal(code: 'invalid', sentence: 'one of ' . implode(', ', VoidAndReplace::EDITABLE_BUYER) . ', as text.', pointer: '/buyer/' . $key);
                    }
                }
            }
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        try {
            $replacement = VoidAndReplace::execute(
                sourceId:        $documentId,
                reason:          $reason,
                fingerprint:     $body['fingerprint'],
                user:            $this->app->getIdentity(),
                buyer:           $buyer,
                beforeNumbering: OrderDocumentIssue::accountTakesReplacement(...),
            );
        } catch (RuntimeException $e) {
            throw new Save(DocumentRefusedException::in($e)?->operatorText() ?? ErrorText::of($e), 409, $e);
        }

        $paidIn = ($replacement->credit_destination ?? null) === CustomerCreditLedger::CREDIT_NOTE_DESTINATION
            ? OrderDocumentIssue::payIn(document: $replacement)
            : null;

        $this->displayItem((int) $replacement->id);

        if ($paidIn !== null) {
            ApiDocument::of($this->app->getDocument())->addMeta('credit_pay_in', [
                'state' => $paidIn->state,
                'balance_after' => $paidIn->entry !== null ? PublishedDecimal::decimal((string) $paidIn->entry->balance_after) : null,
                'reason' => $paidIn->reason !== '' ? $paidIn->reason : null,
            ]);
        }

        return $this;
    }

    /**
     * The rendered document as HTML.
     *
     * GET v1/alfa/documents/:id/html
     *
     *
     * @since  2.0.0
     */
    public function html(): void
    {
        $document = $this->requireDocument();
        $html = DocumentRenderer::render((int) $document->id);

        if (trim($html) === '') {
            throw new Save(
                'The document layout produced no output; check that its layout exists for this document type',
                500,
            );
        }

        $this->app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        $this->app->sendHeaders();

        echo $html;

        $this->app->close();
    }

    /**
     * The rendered document as a PDF.
     *
     * GET v1/alfa/documents/:id/pdf
     *
     * Without the dompdf library, which ships with the package (someone removed it, or a library it needs), the
     * answer is 503 with the sentence that names it: the server lacks a part, the document is fine, and its
     * HTML route still answers.
     *
     *
     * @since  2.0.0
     */
    public function pdf(): void
    {
        $document = $this->requireDocument();

        try {
            $bytes = PdfRenderer::pdfBytes((int) $document->id);
        } catch (PdfLibraryMissingException $e) {
            throw new Save(Text::_('COM_ALFA_DOCUMENT_PDF_LIBRARY_MISSING'), 503, $e);
        } catch (Throwable $e) {
            throw new Save('The document could not be rendered: ' . ErrorText::of($e), 500);
        }

        $this->app->setHeader('Content-Type', 'application/pdf', true);
        $this->app->setHeader(
            'Content-Disposition',
            'inline; filename="' . PdfRenderer::filename($document) . '"',
            true,
        );
        $this->app->setHeader('Content-Length', (string) \strlen($bytes), true);
        $this->app->sendHeaders();

        echo $bytes;

        $this->app->close();
    }

    //  Helpers

    /**
     * The document named by the route, or a 404.
     *
     * PdfRenderer::filename() needs the row, and both renderers would
     * otherwise fail deep inside on a missing id.
     *
     *
     * @since  2.0.0
     */
    private function requireDocument(): object
    {
        $documentId = $this->routeInt('id');

        if ($documentId <= 0) {
            throw new ResourceNotFound('Document not found', 404);
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $row = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_documents'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $documentId, ParameterType::INTEGER),
        )->loadObject();

        if (!$row) {
            throw new ResourceNotFound('Document not found', 404);
        }

        return $row;
    }

    /**
     * The JSON request body, raw body first so a query string cannot shadow it.
     *
     *
     * @since  2.0.0
     */
    private function body(): array
    {
        $decoded = json_decode((string) $this->input->json->getRaw(), true);

        return \is_array($decoded) ? $decoded : (array) $this->input->get('data', [], 'array');
    }

    /**
     * Read a route variable from the bag the router wrote it to.
     *
     * ApiApplication::route() uses $input->post on POST and the main input
     * otherwise; the main input is $_REQUEST-backed, so falling back between
     * them would let a query string shadow the path.
     *
     * @param string $name Route variable name.
     *
     *
     * @since  2.0.0
     */
    private function routeInt(string $name): int
    {
        $bag = strtoupper((string) $this->input->getMethod()) === 'POST'
            ? $this->input->post
            : $this->input;

        return RequestScalar::int($bag, $name, 0);
    }
}
