<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFailedCopyRedirect;
use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFormPermissions;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Throwable;

/**
 * Orderstatus admin controller.
 *
 * @since  1.0.0
 */
class OrderstatusController extends FormController
{
    use HasFormPermissions;
    use HasFailedCopyRedirect;

    /**
     * View used by the cancel toolbar button.
     *
     * @var string
     */
    protected $view_list = 'orderstatuses';

    /**
     * Render the email this status would send and stream the HTML back
     * to the browser. Hit from an `<iframe>` inside the preview modal
     * on the edit screen.
     *
     * Query parameters:
     *   id         (int)    - orderstatus PK to preview.
     *   lang       (string) - language tag (e.g. en-GB) to render in.
     *                         Defaults to the application's current tag.
     *   recipient  (string) - 'customer' or 'admin'. Picks which
     *                         positions JSON to read.
     *
     * Behaviour:
     *   - A GET without a token by design: it only shows a sample e-mail to the signed-in member of staff who opened it,
     *     and changes no record, so another site can make a browser load it but cannot read what it shows.
     *   - Requires orderstatuses.edit and orders.view, before any read.
     *   - A refusal, a status not saved yet, a status that cannot be
     *     read and a failure are said in the frame in words
     *     (framePage()), never a bare word or an empty frame.
     *   - Picks the most recent published `#__alfa_orders` row as the
     *     sample for token resolution. Falls back to a synthetic stub
     *     when the table is empty (fresh install).
     *   - Outputs the rendered email HTML and exits so format=raw
     *     suppresses the Joomla chrome.
     *
     *
     * @since  1.0.0
     */
    public function previewEmail(): void
    {
        $app = $this->app;
        $heading = Text::_('COM_ALFA_ORDERSTATUS_PREVIEW_FAILED_HEADING');

        $this->requireEmailToolRights(heading: $heading);

        $input = $app->getInput();
        $statusId = (int) RequestScalar::int($input, 'id');
        $langTag = trim((string) RequestScalar::string($input, 'lang'));
        $recipient = (string) RequestScalar::cmd($input, 'recipient', 'customer');

        if (!in_array($recipient, ['customer', 'admin'], true)) {
            $recipient = 'customer';
        }
        if ($langTag === '') {
            $langTag = $app->getLanguage()->getTag();
        }
        $this->requireSavedStatus(statusId: $statusId, heading: $heading);

        try {
            $html = EmailService::previewForStatus(
                statusId:  $statusId,
                langTag:   $langTag,
                recipient: $recipient,
            );
        } catch (Throwable $e) {
            Log::add(
                entry:    'OrderstatusController::previewEmail failed: ' . ErrorText::of($e),
                priority: Log::ERROR,
                category: 'com_alfa.orderemail',
            );
            $this->framePage(
                heading:  Text::_('COM_ALFA_ORDERSTATUS_PREVIEW_FAILED_HEADING'),
                sentence: Text::_('COM_ALFA_ORDERSTATUS_PREVIEW_FAILED'),
                reason:   ErrorText::of($e),
            );

            return;
        }

        // No email at all: the status could not be read (removed since the screen was opened), never an empty frame.
        if ($html === '') {
            $this->framePage(heading: $heading, sentence: Text::sprintf('COM_ALFA_ORDEREMAIL_TEST_STATUS_NOT_FOUND', $statusId));
        }

        $app->setHeader('Content-Type', 'text/html; charset=UTF-8', true);
        $app->sendHeaders();
        echo $html;

        $app->close();
    }

    /**
     * Render the send-test-email form inside the modal iframe.
     *
     * GET endpoint. Outputs a small Joomla-themed page with a form:
     *   - Order picker (recent 25 orders)
     *   - Recipient variant (customer / admin)
     *   - Language picker
     *   - Destination email (pre-filled with current admin's email)
     *   - Submit posts to sendTestEmail() in the same iframe.
     *
     *
     * @since  1.0.0
     */
    public function sendTestForm(): void
    {
        $app = $this->app;
        $user = $app->getIdentity();
        $heading = Text::_('COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED');

        $this->requireEmailToolRights(heading: $heading);

        $statusId = (int) RequestScalar::int($app->getInput(), 'id');

        $this->requireSavedStatus(statusId: $statusId, heading: $heading);

        $app->setHeader('Content-Type', 'text/html; charset=UTF-8', true);
        $app->sendHeaders();

        $recipient = (string) RequestScalar::cmd($app->getInput(), 'recipient');
        $recipient = in_array($recipient, ['customer', 'admin'], true) ? $recipient : 'customer';
        $lang = trim((string) RequestScalar::string($app->getInput(), 'lang'));

        echo $this->renderSendTestFormHtml(statusId: $statusId, user: $user, recipient: $recipient, lang: $lang);

        $app->close();
    }

    /**
     * Process the send-test-email form submission.
     *
     * POST endpoint. Reads the form values, calls
     * EmailService::sendTestForStatus, renders a result page in
     * the same iframe ("Sent" / error). The page has a "Send another"
     * link back to sendTestForm.
     *
     *
     * @since  1.0.0
     */
    public function sendTestEmail(): void
    {
        $app = $this->app;
        $heading = Text::_('COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED');

        // State-changing POST (renders and sends an email): require the anti-CSRF token.
        if (!Session::checkToken('post')) {
            $this->framePage(heading: $heading, sentence: Text::_('JINVALID_TOKEN_NOTICE'), status: 403);
        }

        $this->requireEmailToolRights(heading: $heading);

        $input = $app->getInput();

        $statusId = (int) RequestScalar::int($input, 'status_id');

        $this->requireSavedStatus(statusId: $statusId, heading: $heading);
        $orderId = (int) RequestScalar::int($input, 'order_id');
        $langTag = trim((string) RequestScalar::string($input, 'lang'));
        $recipient = (string) RequestScalar::cmd($input, 'recipient', 'customer');
        $destination = trim((string) RequestScalar::string($input, 'destination'));

        if ($langTag === '') {
            $langTag = $app->getLanguage()->getTag();
        }

        $error = null;

        try {
            EmailService::sendTestForStatus(
                orderId:          $orderId,
                statusId:         $statusId,
                langTag:          $langTag,
                recipient:        $recipient,
                destinationEmail: $destination,
            );
        } catch (Throwable $e) {
            $error = ErrorText::of($e);
            Log::add(
                entry:    'OrderstatusController::sendTestEmail failed: ' . ErrorText::of($e),
                priority: Log::WARNING,
                category: 'com_alfa.orderemail',
            );
        }

        $app->setHeader('Content-Type', 'text/html; charset=UTF-8', true);
        $app->sendHeaders();

        echo $this->renderSendTestResultHtml(
            statusId:    $statusId,
            destination: $destination,
            error:       $error,
        );

        $app->close();
    }

    /**
     * Build the send-test form HTML.
     *
     * Self-contained document; runs inside an iframe loaded by the
     * Bootstrap modal. Uses light Bootstrap styling so it visually
     * matches the admin chrome.
     *
     * @param int $statusId Status PK being tested.
     * @param \Joomla\CMS\User\User $user Current admin (for default destination email).
     * @param string $recipient Recipient ('customer'|'admin'), from the composer button.
     * @param string $lang Language tag, from the active composer tab.
     *
     * @return string Complete HTML page.
     *
     * @since  1.0.0
     */
    private function renderSendTestFormHtml(int $statusId, $user, string $recipient = 'customer', string $lang = ''): string
    {
        $orders = $this->loadRecentOrdersForPicker(limit: 25);
        $userEmail = (string) $user->email;

        // Recipient + language are fixed by the composer context (button +
        // active tab), so they're hidden inputs here, not pickers.
        $recipient = in_array($recipient, ['customer', 'admin'], true) ? $recipient : 'customer';

        if ($lang === '') {
            $lang = Factory::getApplication()->getLanguage()->getTag();
        }

        $langObj = LanguageHelper::getLanguages('lang_code')[$lang] ?? null;
        $langName = (string) ($langObj->title_native ?? $lang);
        $rcptLabel = Text::_('COM_ALFA_FORM_FIELDSET_ORDER_STATUS_EMAILS_' . strtoupper($recipient));

        $submitUrl = Route::_(sprintf(
            'index.php?option=com_alfa&task=orderstatus.sendTestEmail&tmpl=component&status_id=%d',
            $statusId,
        ), false);

        $orderOptions = '';
        foreach ($orders as $order) {
            $label = sprintf(
                '#%s - %s',
                EmailService::orderNumber(order: $order),
                (string) ($order->created ?? ''),
            );
            $orderOptions .= sprintf(
                '<option value="%d">%s</option>',
                (int) $order->id,
                htmlspecialchars($label, ENT_COMPAT, 'UTF-8'),
            );
        }

        if ($orderOptions === '') {
            $orderOptions = sprintf(
                '<option value="">%s</option>',
                htmlspecialchars(Text::_('COM_ALFA_ORDEREMAIL_TEST_NO_ORDERS'), ENT_COMPAT, 'UTF-8'),
            );
        }

        $heading = htmlspecialchars(Text::_('COM_ALFA_ORDEREMAIL_TEST_FORM_HEADING'), ENT_COMPAT, 'UTF-8');
        $lblOrder = htmlspecialchars(Text::_('COM_ALFA_ORDEREMAIL_TEST_LBL_ORDER'), ENT_COMPAT, 'UTF-8');
        $lblOrderHint = htmlspecialchars(Text::_('COM_ALFA_ORDEREMAIL_TEST_LBL_ORDER_HINT'), ENT_COMPAT, 'UTF-8');
        $lblDestination = htmlspecialchars(Text::_('COM_ALFA_ORDEREMAIL_TEST_LBL_DESTINATION'), ENT_COMPAT, 'UTF-8');
        $lblSubmit = htmlspecialchars(Text::_('COM_ALFA_ORDEREMAIL_TEST_LBL_SUBMIT'), ENT_COMPAT, 'UTF-8');
        $userEmailEsc = htmlspecialchars($userEmail, ENT_COMPAT, 'UTF-8');
        $submitUrlEsc = htmlspecialchars($submitUrl, ENT_COMPAT, 'UTF-8');

        // Read-only context line: which email is being tested.
        $context = htmlspecialchars(
            Text::sprintf('COM_ALFA_ORDEREMAIL_TEST_CONTEXT', $rcptLabel, $langName),
            ENT_COMPAT,
            'UTF-8',
        );
        $recipientEsc = htmlspecialchars($recipient, ENT_COMPAT, 'UTF-8');
        $langEsc = htmlspecialchars($lang, ENT_COMPAT, 'UTF-8');
        $token = Session::getFormToken();
        $language = htmlspecialchars($this->app->getLanguage()->getTag(), ENT_COMPAT, 'UTF-8');
        $pageTitle = htmlspecialchars(Text::_('COM_ALFA_ORDEREMAIL_TEST_MODAL_TITLE'), ENT_COMPAT, 'UTF-8');
        $stylesheetUrl = htmlspecialchars(Uri::root(true) . '/media/templates/administrator/atum/css/template.min.css', ENT_COMPAT, 'UTF-8');

        return <<<HTML
            <!doctype html>
            <html lang="{$language}">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width,initial-scale=1">
                <title>{$pageTitle}</title>
                <link rel="stylesheet" href="{$stylesheetUrl}">
            </head>
            <body class="bg-light">
                <div class="container py-4" style="max-width:560px;">
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <h5 class="card-title mb-2">{$heading}</h5>
                            <p class="text-muted small mb-4">{$context}</p>
                            <form method="post" action="{$submitUrlEsc}">
                                <input type="hidden" name="{$token}" value="1">
                                <input type="hidden" name="recipient" value="{$recipientEsc}">
                                <input type="hidden" name="lang" value="{$langEsc}">
                                <div class="mb-3">
                                    <label for="test-order" class="form-label fw-semibold">{$lblOrder}</label>
                                    <select id="test-order" name="order_id" class="form-select" required>{$orderOptions}</select>
                                    <div class="form-text">{$lblOrderHint}</div>
                                </div>
                                <div class="mb-3">
                                    <label for="test-destination" class="form-label fw-semibold">{$lblDestination}</label>
                                    <input id="test-destination" type="email" name="destination" class="form-control" value="{$userEmailEsc}" required>
                                </div>
                                <div class="text-end mt-4">
                                    <button type="submit" class="btn btn-primary">{$lblSubmit}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </body>
            </html>
            HTML;
    }

    /**
     * Build the result page (success or error) shown after submission.
     *
     * @param int $statusId Status PK (for "Send another" link).
     * @param string $destination Destination email (for confirmation).
     * @param string|null $error Error message or null on success.
     *
     * @return string Complete HTML page.
     *
     * @since  1.0.0
     */
    private function renderSendTestResultHtml(int $statusId, string $destination, ?string $error): string
    {
        $isError = $error !== null;
        $alertClass = $isError ? 'alert-danger' : 'alert-success';

        $title = htmlspecialchars(
            Text::_($isError ? 'COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED' : 'COM_ALFA_ORDEREMAIL_TEST_RESULT_OK'),
            ENT_COMPAT,
            'UTF-8',
        );

        $body = $isError
            ? htmlspecialchars((string) $error, ENT_COMPAT, 'UTF-8')
            : htmlspecialchars(
                Text::sprintf('COM_ALFA_ORDEREMAIL_TEST_RESULT_OK_BODY', $destination),
                ENT_COMPAT,
                'UTF-8',
            );

        $backUrl = Route::_(sprintf(
            'index.php?option=com_alfa&task=orderstatus.sendTestForm&tmpl=component&id=%d',
            $statusId,
        ), false);
        $backUrlEsc = htmlspecialchars($backUrl, ENT_COMPAT, 'UTF-8');

        $backLabel = htmlspecialchars(Text::_('COM_ALFA_ORDEREMAIL_TEST_RESULT_BACK'), ENT_COMPAT, 'UTF-8');

        // tmpl=component strips chrome but Joomla still emits the admin
        // template's CSS; that ships Bootstrap so .alert / .btn-link work
        // without any local styles.
        $bootstrapUrl = Uri::root(true) . '/media/templates/administrator/atum/css/template.min.css';
        $language = htmlspecialchars($this->app->getLanguage()->getTag(), ENT_COMPAT, 'UTF-8');

        return <<<HTML
            <!doctype html>
            <html lang="{$language}">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width,initial-scale=1">
                <title>{$title}</title>
                <link rel="stylesheet" href="{$bootstrapUrl}">
            </head>
            <body class="p-4">
                <div class="container" style="max-width:560px;">
                    <div class="alert {$alertClass}" role="alert">
                        <h4 class="alert-heading mb-2">{$title}</h4>
                        <p class="mb-0">{$body}</p>
                    </div>
                    <div class="text-center mt-3">
                        <a class="btn btn-link" href="{$backUrlEsc}">&larr; {$backLabel}</a>
                    </div>
                </div>
            </body>
            </html>
            HTML;
    }

    /**
     * Load the most recent orders for the send-test form's picker.
     *
     * Plain `#__alfa_orders` rows ordered by created DESC. Limited to
     * keep the dropdown manageable; admin who needs an older order can
     * always pick the closest recent one for token resolution (the
     * tokens that vary between orders are mostly customer/items, and
     * any recent order will exercise them).
     *
     * @param int $limit Max rows.
     *
     * @return object[]
     *
     * @since  1.0.0
     */
    private function loadRecentOrdersForPicker(int $limit): array
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('id'),
                    $db->quoteName('created'),
                ])
                ->from($db->quoteName('#__alfa_orders'))
                ->order($db->quoteName('created') . ' DESC')
                ->setLimit($limit);

            $db->setQuery(query: $query);

            return $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Refuse, in the tool's frame, an account that may not use the email tools.
     *
     * The tools render and send real orders (recent orders, their customers, their emails), so editing statuses is not
     * enough: the orders must be viewable too. Refused with Joomla's own no-permission sentence under the tool's heading.
     *
     * @param string $heading The tool's heading, e.g. "Could not send the test" for Send test.
     *
     *
     * @since  2.3.0
     */
    private function requireEmailToolRights(string $heading): void
    {
        $user = $this->app->getIdentity();

        if (
            $user === null
            || !AlfaHelper::can(section: 'orderstatuses', action: 'edit', user: $user)
            || !AlfaHelper::can(section: 'orders', action: 'view', user: $user)
        ) {
            $this->framePage(heading: $heading, sentence: Text::_('JERROR_ALERTNOAUTHOR'), status: 403);
        }
    }

    /**
     * Stop, in the tool's frame, when the request names no saved order status.
     *
     * The tools read the status's saved emails, so a status that is not saved yet has none: the page says to save it
     * first. The buttons show only on a saved status, so this is an address typed or kept from before.
     *
     * @param int $statusId The status the request names; 0 for none.
     * @param string $heading The tool's heading, e.g. "The email preview could not be shown" for Preview email.
     *
     *
     * @since  2.3.0
     */
    private function requireSavedStatus(int $statusId, string $heading): void
    {
        if ($statusId <= 0) {
            $this->framePage(heading: $heading, sentence: Text::_('COM_ALFA_ORDERSTATUS_EMAIL_NOT_SAVED'));
        }
    }

    /**
     * Say why in the tool's own frame, and end the request.
     *
     * Preview email and Send test open in a frame of the status's edit screen, so this small page is what the person
     * reads there: the tool's heading, a plain sentence of what happened and what to do, and below it the reason a
     * failure gave, all in the administrator's language. For example, a preview whose email could not be put together
     * shows "The email preview could not be shown", the sentence that says to correct it and save the status, and the
     * failure's own line.
     *
     * @param string $heading The tool's heading.
     * @param string $sentence What happened and what to do.
     * @param string $reason The failure's own words, shown below the sentence; empty for none.
     * @param int $status The answer's HTTP status: 403 for a refusal, 200 for anything else.
     *
     *
     * @since  2.3.0
     */
    private function framePage(string $heading, string $sentence, string $reason = '', int $status = 200): void
    {
        $language = htmlspecialchars($this->app->getLanguage()->getTag(), ENT_COMPAT, 'UTF-8');
        $heading = htmlspecialchars($heading, ENT_COMPAT, 'UTF-8');
        $sentence = htmlspecialchars($sentence, ENT_COMPAT, 'UTF-8');
        $reason = $reason !== '' ? '<p class="reason">' . htmlspecialchars($reason, ENT_COMPAT, 'UTF-8') . '</p>' : '';

        if ($status !== 200) {
            $this->app->setHeader('status', (string) $status, true);
        }

        $this->app->setHeader('Content-Type', 'text/html; charset=UTF-8', true);
        $this->app->sendHeaders();

        echo '<!doctype html><html lang="' . $language . '"><head><meta charset="UTF-8"><title>' . $heading . '</title>'
            . '<style>body{margin:0;padding:40px;font-family:-apple-system,Helvetica,Arial,sans-serif;background:#fef6ec;color:#1c1814;}'
            . 'h1{font-size:18px;margin:0 0 12px 0;color:#a44a2b;}p{margin:0 0 12px 0;font-size:14px;line-height:1.5;}'
            . '.reason{font-family:ui-monospace,Menlo,monospace;font-size:13px;}</style>'
            . '</head><body><h1>' . $heading . '</h1><p>' . $sentence . '</p>' . $reason . '</body></html>';

        $this->app->close();
    }
}
