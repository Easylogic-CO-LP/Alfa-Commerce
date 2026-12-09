<?php

/**
 * No suite sends mail.
 *
 * WHY THIS EXISTS. A suite that places an order or changes its status makes
 * the product tell the customer, and the product hands that message to the
 * site's mailer. On a site whose mail is on, the message really leaves: the
 * core gate handed 91 of them to the mailer in one run, through an account
 * its provider caps at 90 an hour, and some were addressed to a real mailbox.
 *
 * WHAT IT DOES. It switches the site's "send mail" setting off in the
 * configuration THIS PROCESS holds, and nowhere else. Nothing on disk changes
 * and the next process reads the site's own setting again. Joomla's mailer
 * asks that setting before every message and refuses when it is off, so the
 * product does everything it does up to the hand-off (it builds the message,
 * it logs the refusal) and nothing is sent.
 *
 * WHO CALLS IT. Every suite that was measured handing a message to the
 * mailer, once, as soon as the container exists:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
 *   MailOff::engage();
 *
 * The measurement is a run of each roster entry on a site whose mailer hands
 * every message to a counting stand-in; a suite that reaches the mailer and
 * does not call this shows there with its count.
 *
 * An arm that asserts a message WAS handed over reads what the product
 * recorded about it, never the mailer's own answer: with mail off the mailer
 * answers "disabled" for every message.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

final class MailOff
{
    /**
     * Switch mail off for this process.
     *
     * The container's configuration is the one every application of the
     * process is built on, so one call covers an application made before it
     * and every one made after it. An application already in place that was
     * built on a configuration of its own is told as well.
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function engage(): void
    {
        Factory::getContainer()->get('config')->set('mailonline', false);

        if (Factory::$application !== null) {
            Factory::$application->set('mailonline', false);
        }
    }
}
