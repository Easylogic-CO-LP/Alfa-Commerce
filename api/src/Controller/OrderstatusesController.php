<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Api\Model\OrderstatusModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\Exception\MailDisabledException;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Throwable;

/**
 * The Orderstatuses controller
 *
 * @since  1.0.0
 */
class OrderstatusesController extends ApiController
{
    use HasApiGuards {
        preprocessSaveData as private guardedPreprocessSaveData;
        refuseUnwrittenKeys as private guardedRefuseUnwrittenKeys;
        taskAccess as private guardedTaskAccess;
    }

    /**
     * The e-mails' parts a write takes, in the read's shape: {"<language>": {"<part>": text}}.
     *
     * @since  3.0.0
     */
    private const EMAIL_PARTS = ['email_positions_customer', 'email_positions_admin'];

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'orderstatuses';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'orderstatuses';

    /**
     * Orderstatuses list view amended to add filtering of data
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

        if (\array_key_exists('state', $apiFilterInfo)) {
            $this->modelState->set('filter.state', RequestScalar::member($apiFilterInfo, 'state', 'INT', 'filter'));
        }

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
     * Refuse the write's unwritten keys, then e-mail parts that cannot be read: each of email_positions_customer and
     * email_positions_admin an object of the shop's content languages, each language an object of its parts' texts.
     *
     * @param bool $update Whether the write is an update.
     *
     * @throws Save When they cannot (422).
     *
     * @since  3.0.0
     */
    protected function refuseUnwrittenKeys(bool $update): void
    {
        $this->guardedRefuseUnwrittenKeys(update: $update);
        $body = $this->requestBody();
        $languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

        foreach (self::EMAIL_PARTS as $field) {
            if (!\array_key_exists($field, $body)) {
                continue;
            }

            $parts = $body[$field];

            if (!\is_array($parts) || ($parts !== [] && array_is_list($parts))) {
                throw new Save($field . ': send an object of language to the e-mail\'s parts, {"' . ($languages[0] ?? 'en_gb') . '": {"subject": "Your order {order_number}"}}. Nothing was saved.', 422);
            }

            foreach ($parts as $language => $texts) {
                if (!\in_array(MultilingualHelper::normaliseTag(tag: (string) $language), $languages, true) || !\is_array($texts) || ($texts !== [] && array_is_list($texts))) {
                    throw new Save($field . '/' . $language . ': send the parts of a content language of the shop (' . implode(', ', $languages) . '), an object of part to text. Nothing was saved.', 422);
                }

                foreach ($texts as $part => $text) {
                    if (!\is_string($text) || preg_match('/^[A-Za-z0-9_-]+$/', (string) $part) !== 1) {
                        throw new Save($field . '/' . $language . '/' . $part . ': send a part\'s name (letters, digits, _ and -) and its text. Nothing was saved.', 422);
                    }
                }
            }
        }
    }

    /**
     * The e-mails' parts as the Emails tab posts them, one key a language and a part (<field>_<language>_<part>): each
     * language the body names laid over its stored parts, so a part the body leaves out keeps its text; a language it
     * leaves out is not touched.
     *
     * @param array $data The write's data.
     *
     *
     * @since  3.0.0
     */
    protected function preprocessSaveData(array $data): array
    {
        $body = $this->requestBody();
        $sent = array_intersect_key($body, array_flip(self::EMAIL_PARTS));
        $id = (int) ($data['id'] ?? 0);
        $stored = $sent !== [] && $id > 0 ? OrderstatusModel::emailPositionsOf(statusId: $id) : [];

        foreach ($sent as $field => $languages) {
            unset($data[$field]);

            foreach ((array) $languages as $language => $texts) {
                $language = MultilingualHelper::normaliseTag(tag: (string) $language);

                foreach (array_replace($stored[$field][$language] ?? [], (array) $texts) as $part => $text) {
                    $data[$field . '_' . $language . '_' . $part] = (string) $text;
                }
            }
        }

        return $this->guardedPreprocessSaveData(data: $data);
    }

    /**
     * What each task asks: the e-mail tools ask what the status form's Preview and Send test ask, Order Statuses: Edit
     * and Orders: View (they render and send real orders, their customers and their e-mails); the rest as every list.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        if ($task === 'emailPreview' || $task === 'testEmail') {
            return ApiTaskAccess::asks($this->actionPermission(action: 'edit'), AlfaHelper::permissionName(section: 'orders', action: 'view'));
        }

        return $this->guardedTaskAccess(task: $task);
    }

    /**
     * GET v1/alfa/orderstatuses/:id/email-preview?recipient=customer|admin&lang=en-GB: the e-mail the status sends, as
     * the status form's Preview draws it (EmailService::previewForStatus()): its HTML, filled from the newest order with
     * lines, or a stand-in order on a shop without one. recipient is the customer's e-mail (the default) or the staff's,
     * lang a content language of the shop (the request's language by default); another value is refused (400).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function emailPreview()
    {
        $id = $this->requireStatus();
        $recipient = $this->emailRecipient(value: RequestScalar::string($this->input, 'recipient', 'customer'));
        $language = $this->emailLanguage(value: RequestScalar::string($this->input, 'lang'));

        if ($recipient === null || $language === null) {
            throw new Save(($recipient === null ? 'recipient: send customer or admin.' : 'lang: send a content language of the shop (' . implode(', ', array_keys(LanguageHelper::getLanguages('lang_code'))) . ').') . ' Nothing was read.', 400);
        }

        return $this->answer(data: [
            'id' => $id,
            'recipient' => $recipient,
            'language' => $language,
            'html' => EmailService::previewForStatus(statusId: $id, langTag: $language, recipient: $recipient),
        ]);
    }

    /**
     * POST v1/alfa/orderstatuses/:id/test-email {"order_id", "destination", "recipient"?, "lang"?}: the status form's
     * Send test, by the code it runs (EmailService::sendTestForStatus()): the status's e-mail for that order, its
     * customer's (the default) or its staff's, in that content language (the request's by default), sent to that one
     * address with [TEST] before its subject, whatever the status's own switches say. Answers what was sent and
     * meta.message, the screen's sentence. Refused at its pointer (422): an address that is not one, an order that is
     * not one, a recipient or a language the shop does not have, a recipient whose e-mail has no parts. With the site's
     * mail off the message is composed and the mailer refuses it: 409 mail_off, Joomla's sentence.
     *
     * @return static
     *
     * @throws Save When the mail server refused it (502, with its words), or the shop's own work stopped it (500, the
     *              reason in the log).
     *
     * @since  3.0.0
     */
    public function testEmail()
    {
        $id = $this->requireStatus();
        $body = $this->bodyObject(example: '{"order_id": 12, "destination": "test@example.com", "recipient": "customer", "lang": "en-GB"}');
        $warnings = $this->unknownKeys(body: $body, keys: ['order_id', 'destination', 'recipient', 'lang'], what: 'a test e-mail');
        $recipient = $this->emailRecipient(value: $body['recipient'] ?? 'customer');
        $language = $this->emailLanguage(value: $body['lang'] ?? '');
        $orderId = $body['order_id'] ?? null;
        $refusals = [];

        if ($recipient === null) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'recipient: send customer or admin.', pointer: '/recipient');
        }

        if ($language === null) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'lang: send a content language of the shop (' . implode(', ', array_keys(LanguageHelper::getLanguages('lang_code'))) . ').', pointer: '/lang');
        }

        if (!\is_int($orderId) || $orderId <= 0) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'order_id: send the id of an order.', pointer: '/order_id');
        }

        if (!\is_string($body['destination'] ?? null)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'destination: send the address to send it to.', pointer: '/destination');
        }

        if ($refusals !== [] || $recipient === null || $language === null || !\is_int($orderId)) {
            return $this->refuse(refusals: $refusals);
        }

        $destination = trim((string) $body['destination']);

        try {
            EmailService::sendTestForStatus(orderId: $orderId, statusId: $id, langTag: $language, recipient: $recipient, destinationEmail: $destination);
        } catch (RefusedException $e) {
            return $this->refuse(refusals: [$e->refusal]);
        } catch (MailDisabledException $e) {
            return $this->refuse(refusals: [new Refusal(code: 'mail_off', sentence: ErrorText::of($e), status: Refusal::CONFLICT)]);
        } catch (Throwable $e) {
            if (EmailService::stoppedInTheShop(failure: $e)) {
                throw $this->failed(
                    failure: $e,
                    what: 'Order status #' . $id . ': the test e-mail was not sent over REST',
                    sentence: Text::_('COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED') . ': ' . Text::_('COM_ALFA_LOG_SAYS_WHY') . '.',
                    category: 'com_alfa.orderemail',
                );
            }

            Log::add(entry: 'Order status #' . $id . ': the test e-mail was not sent: ' . ErrorText::of($e), priority: Log::WARNING, category: 'com_alfa.orderemail');

            throw new Save(Text::_('COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED') . ' ' . ErrorText::of($e), 502, $e);
        }

        $this->app->getDocument()->addMeta('message', Text::sprintf('COM_ALFA_ORDEREMAIL_TEST_RESULT_OK_BODY', $destination));

        return $this->answer(data: ['id' => $id, 'order_id' => $orderId, 'recipient' => $recipient, 'language' => $language, 'destination' => $destination], warnings: $warnings);
    }

    /**
     * The status the route names; 404 when there is none.
     *
     * @throws ResourceNotFound When there is none (404).
     *
     * @since  3.0.0
     */
    private function requireStatus(): int
    {
        $id = $this->routeId(name: 'id');
        $db = Factory::getContainer()->get('DatabaseDriver');

        if ($id <= 0 || (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_orders_statuses') . ' WHERE ' . $db->quoteName('id') . ' = ' . $id)->loadResult() === 0) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $id;
    }

    /**
     * Whose e-mail: customer or admin, as the screen names them; null for another value.
     *
     * @param mixed $value The value sent.
     *
     * @since  3.0.0
     */
    private function emailRecipient(mixed $value): ?string
    {
        return \in_array($value, ['customer', 'admin'], true) ? $value : null;
    }

    /**
     * The content language a tag names (en-GB or en_gb), as Joomla tags it; the request's language for none, null for a
     * language the shop does not have.
     *
     * @param mixed $value The value sent.
     *
     * @since  3.0.0
     */
    private function emailLanguage(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }

        $wanted = MultilingualHelper::normaliseTag(tag: trim($value) !== '' ? $value : $this->app->getLanguage()->getTag());

        foreach (array_keys(LanguageHelper::getLanguages('lang_code')) as $tag) {
            if (MultilingualHelper::normaliseTag(tag: (string) $tag) === $wanted) {
                return (string) $tag;
            }
        }

        return null;
    }

    /**
     * An order status is deleted from the trash only, as the administrator's list of order statuses deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
