<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\StockAlert\Task;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\MailHandover;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\BuyableUnit;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlertMail;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskFailure;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskRun;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * stock.alert_email: the back-in-stock e-mail of one request, written by the unit's job (stock.alerts) once the unit
 * can be bought. Sent with the shop's mailer ({@see EmailService::mailer()}: Joomla's sender, the store e-mail as the
 * address to reply to), composed by {@see StockAlertMail} in the request's language, and the request marked sent.
 *
 * The request is a unit (alert:<id>): recorded sent, never sent again. A request deleted meanwhile (unsubscribed, or
 * deleted by staff) or already sent is owed nothing; a unit its customer can no longer buy when the task runs is owed
 * nothing now, and the request waits again ({@see StockAlerts::waitAgain()}). Refused before or by the server:
 * retried with backoff. Handed over with no answer: held for staff (Resend). Sending mail switched off: failed at
 * once, never retried by itself. A request whose e-mail did not go waits no more: it goes by this task alone. No
 * address is written to the task's history or a log: a failure's text has the address taken out.
 *
 * @since  2.3.0
 */
final class StockAlertEmail implements TaskHandler
{
    /**
     * The handler's name.
     *
     * @since  2.3.0
     */
    public const NAME = 'stock.alert_email';

    /**
     * {@inheritdoc}
     *
     * @since  2.3.0
     */
    public function policy(): TaskPolicy
    {
        return new TaskPolicy(
            label: 'COM_ALFA_TASKS_HANDLER_STOCK_ALERT_EMAIL',
            retries: true,
            needsApplication: true,
            staffAction: TaskPolicy::ACTION_RESEND,
            sendsMail: true,
        );
    }

    /**
     * {@inheritdoc}
     *
     * @since  2.3.0
     */
    public function run(TaskRun $run): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $alerts = new StockAlerts($db);
        $id = (int) ($run->payload()['alert'] ?? 0);
        $alert = $alerts->find(id: $id);

        if ($alert === null || $alert->notified !== null) {
            return;
        }

        $unit = 'alert:' . $id;

        $buyable = (new BuyableUnit($db))->by(
            itemId: (int) $alert->id_item,
            combinationId: (int) $alert->id_combination,
            userId: (int) $alert->id_user,
            placeId: (int) $alert->id_place,
        );

        if (!$buyable) {
            $alerts->waitAgain(alert: $alert);

            return;
        }

        if (!$run->shouldAttempt(unit: $unit)) {
            return;
        }

        if (!Factory::getApplication()->get('mailonline', 1)) {
            $run->unit(unit: $unit, outcome: TaskRun::FAILED, error: OrderStatusEmail::MAIL_OFF);

            throw TaskFailure::failed(message: OrderStatusEmail::MAIL_OFF . ', so nothing was sent to ' . $unit . '. Resend it once mail is on.');
        }

        $address = (string) $alert->email;
        // A failure's text with the address taken out: the server's answer may quote it.
        $said = static fn (Throwable $failure): string => str_ireplace($address, '<address>', ErrorText::of($failure));

        try {
            $secret = StockAlerts::unsubscribeSecret(id: $id, secret: (string) Factory::getApplication()->get('secret', ''));
            $alerts->keepToken(id: $id, secret: $secret);
            $mail = StockAlertMail::compose(alert: $alert, secret: $secret);
            $mailer = EmailService::mailer();
            $mailer->isHtml(true);
            $mailer->addRecipient($address);
            $mailer->setSubject($mail['subject']);
            $mailer->setBody($mail['html']);
            $watch = MailHandover::watch(mailer: $mailer);
        } catch (Throwable $e) {
            // Raised before the message was handed over: nothing was delivered.
            throw TaskFailure::retry(message: $said($e));
        }

        $sent = false;
        $error = '';

        try {
            $sent = $mailer->Send() !== false;
        } catch (Throwable $e) {
            $error = $said($e);
        }

        $outcome = $sent ? EmailService::OUTCOME_SENT : $watch->outcome(sent: false);

        if ($outcome === EmailService::OUTCOME_SENT) {
            $alerts->markSent(id: $id, now: gmdate('Y-m-d H:i:s'));
        }

        $run->unit(unit: $unit, outcome: match ($outcome) {
            EmailService::OUTCOME_SENT => TaskRun::DONE,
            EmailService::OUTCOME_UNKNOWN => TaskRun::UNKNOWN,
            default => TaskRun::FAILED,
        }, error: $outcome === EmailService::OUTCOME_SENT ? '' : ($error !== '' ? $error : 'The mailer did not send the message.'));

        if ($outcome === EmailService::OUTCOME_UNKNOWN) {
            throw TaskFailure::unknown(message: 'Handed over with no answer: ' . $unit . '.');
        }

        if ($outcome !== EmailService::OUTCOME_SENT) {
            throw TaskFailure::retry(message: 'Not delivered: ' . $unit . '.');
        }
    }
}
