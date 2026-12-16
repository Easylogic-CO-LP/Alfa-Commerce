<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Background\WorkState;
use Alfa\Component\Alfa\Administrator\Helper\ActionLogHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Site\Service\Order\PayAgain;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * The order screen's two e-mail buttons, as one piece of code for the screen and the REST API: Send payment link (the
 * payments panel) and the Status e-mail card's Send again. Each refuses what its button refuses, writes Joomla's User
 * Actions Log as the button did, and answers the outcome; the caller says it in its own way (a message on the screen,
 * the answer of a route).
 *
 * @since  3.0.0
 */
final class OrderMailActions
{
    /**
     * The payment link's sentences, read before the e-mail is sent: the e-mail loads the order's language over the
     * request's. Each %s is the recipient, the failure's reason for failed.
     *
     * @return array<string, string> By outcome (EmailService::OUTCOME_*), no_address, and log (the failure's reason
     *                               where only the log may give it).
     *
     * @since  3.0.0
     */
    public static function paymentLinkSentences(): array
    {
        return [
            EmailService::OUTCOME_SENT => Text::_('COM_ALFA_ORDER_PAYMENT_LINK_SENT'),
            EmailService::OUTCOME_UNKNOWN => Text::_('COM_ALFA_ORDER_PAYMENT_LINK_UNKNOWN'),
            EmailService::OUTCOME_MAIL_OFF => Text::_('COM_ALFA_ORDER_PAYMENT_LINK_MAIL_OFF'),
            EmailService::OUTCOME_FAILED => Text::_('COM_ALFA_ORDER_PAYMENT_LINK_FAILED'),
            'no_address' => Text::_('COM_ALFA_ORDER_PAYMENT_LINK_NO_ADDRESS'),
            'log' => Text::_('COM_ALFA_LOG_SAYS_WHY'),
        ];
    }

    /**
     * E-mail the customer the order's payment link (EmailService::sendPaymentLink()). The order must be one its
     * customer may pay again (PayAgain::verdict(), the rule the confirmation page and the order e-mail read); the link
     * is the confirmation page's Pay now, so every use of it is checked again. A link sent, or handed over with no
     * answer and so perhaps delivered, is written to Joomla's User Actions Log in the actor's name.
     *
     * @param int $orderId The order.
     * @param User $actor Who asks.
     *
     * @return array{outcome: string, recipient: string, error: string, in_shop: bool} The outcome
     *                                                                                 (EmailService::OUTCOME_*), the
     *                                                                                 address, the failure's reason and
     *                                                                                 whether the shop's own work
     *                                                                                 stopped it, not the mail server.
     *
     * @throws RefusedException When the order may not be paid again (409, the verdict's sentence).
     *
     * @since  3.0.0
     */
    public static function sendPaymentLink(int $orderId, User $actor): array
    {
        $verdict = PayAgain::verdict(orderId: $orderId);

        if ($verdict !== PayAgain::OPEN) {
            throw RefusedException::conflict(code: 'not_payable', sentence: Text::_(match ($verdict) {
                PayAgain::CATALOGUE_ONLY => 'COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_CATALOGUE_ONLY',
                PayAgain::NOTHING_DUE => 'COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_NOTHING_DUE',
                PayAgain::CLOSED => 'COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_CLOSED',
                PayAgain::HELD => 'COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_HELD',
                PayAgain::REFUND => 'COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_REFUND',
                PayAgain::GATEWAY => 'COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_GATEWAY',
                default => 'COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_NOT_AVAILABLE',
            }));
        }

        $sent = EmailService::sendPaymentLink(orderId: $orderId);

        if ($sent['outcome'] === EmailService::OUTCOME_SENT || $sent['outcome'] === EmailService::OUTCOME_UNKNOWN) {
            $order = self::order(orderId: $orderId);

            ActionLogHelper::write(
                extension: 'com_alfa',
                languageKey: 'COM_ALFA_ACTIONLOG_ORDER_PAYMENT_LINK_SENT',
                facts: [
                    'title' => $order !== null ? EmailService::orderNumber(order: $order) : '#' . $orderId,
                    'itemlink' => 'index.php?option=com_alfa&task=order.edit&id=' . $orderId,
                    'email' => $sent['recipient'],
                ],
                itemId: $orderId,
                actor: $actor,
            );
        }

        return $sent;
    }

    /**
     * Send the e-mail of the order's current status again, with an optional note to the customer: the Status e-mail
     * card. The note is filtered and validated through the card's form (forms/order_status_email.xml). The customer is
     * told whatever the status says, and the staff the status tells get theirs; the lines, totals, payments and parcels
     * are the order's as they stand now. The ask goes on the history in the actor's name (OrderStatusEmail::sendAgain()),
     * the e-mail's own record follows it, and Joomla's User Actions Log gets a row; the single runs at the commit when
     * nothing holds it, so its state is read after.
     *
     * @param int $orderId The order.
     * @param array $posted The card's values: note.
     * @param User $actor Who asks.
     *
     * @return array{task: int, state: WorkState|null, failure: string, status: string, recipient: string} The task that
     *                                                                                                     sends it, where
     *                                                                                                     it ended, the
     *                                                                                                     status's name
     *                                                                                                     and the address,
     *                                                                                                     '' when the
     *                                                                                                     order has none.
     *
     * @throws RefusedException When the note is refused (422 at /note) or the order has no status (404).
     *
     * @since  3.0.0
     */
    public static function resendStatusEmail(int $orderId, array $posted, User $actor): array
    {
        $form = Factory::getContainer()->get(FormFactoryInterface::class)->createForm('com_alfa.order.status_email', ['control' => 'status_email']);
        $form->loadFile(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/order_status_email.xml');
        $data = $form->filter($posted);

        if (!$form->validate($data)) {
            throw RefusedException::invalid(code: 'invalid', sentence: implode(' ', array_map(static fn ($error): string => ErrorText::of($error), $form->getErrors())), pointer: '/note');
        }

        $order = self::order(orderId: $orderId);
        $statusId = (int) ($order->id_order_status ?? 0);

        if ($order === null || $statusId <= 0) {
            throw new RefusedException(new Refusal(code: 'not_found', sentence: Text::_('COM_ALFA_ORDER_NOT_FOUND'), status: Refusal::NOT_FOUND));
        }

        // The status's name in the request's language, read before the single runs: the e-mail loads the order's.
        $statusName = OrderStatusHelper::name($statusId);
        // An order with no customer address is still sent: the staff the status tells get theirs, and the caller says
        // the customer has none.
        $recipient = OrderIdentity::notificationEmail($order);
        $task = OrderStatusEmail::sendAgain(orderId: $orderId, statusId: $statusId, note: trim((string) ($data['note'] ?? '')), userId: (int) $actor->id);

        ActionLogHelper::write(
            extension: 'com_alfa',
            languageKey: 'COM_ALFA_ACTIONLOG_ORDER_STATUS_EMAIL_RESENT',
            facts: [
                'title' => EmailService::orderNumber(order: $order),
                'itemlink' => 'index.php?option=com_alfa&task=order.edit&id=' . $orderId,
                'email' => $recipient,
            ],
            itemId: $orderId,
            actor: $actor,
        );

        $ended = BackgroundWork::core()->find($task);

        return [
            'task' => $task,
            'state' => $ended?->state,
            'failure' => (string) ($ended->failure ?? ''),
            'status' => $statusName,
            'recipient' => $recipient,
        ];
    }

    /**
     * The order's row, or null when there is none.
     *
     * @param int $orderId The order.
     *
     * @since  3.0.0
     */
    private static function order(int $orderId): ?object
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $order = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = ' . $orderId),
        )->loadObject();

        return \is_object($order) ? $order : null;
    }
}
