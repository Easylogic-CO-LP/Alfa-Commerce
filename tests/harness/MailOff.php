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
 * asks that setting before every message and refuses when it is off. And it
 * puts a stand-in in the place of Joomla's mailers (MailOffMailers in the
 * container's MailerFactoryInterface): every mailer the process makes from
 * then on refuses every message as Joomla's does with mail off, whatever the
 * setting says later, and is told of it first, with the message's subject and
 * how many it was addressed to (refused()). So the product does everything it
 * does up to the hand-off (it builds the message, it logs the refusal) and
 * nothing is sent. Given a record file, the refusals of every process that
 * names the same file are kept there together (IsolatedRun names its run's),
 * and every process this one starts that engages MailOff keeps its refusals
 * in the same file (RECORD, in the environment).
 *
 * WHO CALLS IT. Every PHP process of a suite that SuiteRun runs, as soon as
 * Joomla's container stands (tests/harness/SuiteStart.php): the suites
 * and the workers they start never need to. A REST request of ApiCall engages
 * it in its own process (tests/harness/ApiCallWorker.php), and IsolatedRun
 * with its run's record. A suite run by hand outside SuiteRun calls it once,
 * as soon as the container exists:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
 *   MailOff::engage();
 *
 * An arm that asserts a message WAS handed over reads what the product
 * recorded about it, or refused(), never the mailer's own answer: with mail
 * off the mailer answers "disabled" for every message.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\Exception\MailDisabledException;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailerInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\DI\Container;
use Joomla\DI\ContainerResource;
use Joomla\Registry\Registry;

final class MailOff
{
    /** The environment variable that names the record file to the processes this one starts. */
    public const RECORD = 'ALFA_MAIL_OFF_RECORD';

    /** @var string|null The file the refusals are kept in for every process that names it; null: this process alone. */
    private static ?string $record = null;

    /** @var list<string> The refusals of this process, when no file is named. */
    private static array $refused = [];

    /**
     * Switch mail off for this process, and put the stand-in in the place of Joomla's mailers.
     *
     * The container's configuration is the one every application of the
     * process is built on, so one call covers an application made before it
     * and every one made after it. An application already in place that was
     * built on a configuration of its own is told as well. A mailer made
     * before the call (Factory::getMailer()'s own) still asks the setting.
     *
     * @param string|null $record The file the refusals are kept in, shared by every process that names it; null keeps the
     *                            file an earlier call named, else the one the process that started this one named, else
     *                            none (the refusals are kept in this process).
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function engage(?string $record = null): void
    {
        $container = Factory::getContainer();
        $container->get('config')->set('mailonline', false);

        // An application of its own configuration is told as well; a suite's stand-in application, which keeps no
        // configuration (no set()), has nothing to tell (build 90: language-tag's stopped here).
        if (Factory::$application !== null && method_exists(Factory::$application, 'set')) {
            Factory::$application->set('mailonline', false);
        }

        $inherited = getenv(self::RECORD);
        self::$record = $record ?? self::$record ?? (\is_string($inherited) && $inherited !== '' ? $inherited : null);

        if (self::$record !== null) {
            putenv(self::RECORD . '=' . self::$record);
        }

        // Joomla's mailer factory is a protected service: its place is taken as the container keeps it.
        $resources = new \ReflectionProperty(Container::class, 'resources');
        $resources->setValue($container, [MailerFactoryInterface::class => new ContainerResource(
            $container,
            new MailOffMailers($container->get('config')),
            ContainerResource::SHARE | ContainerResource::PROTECT,
        )] + $resources->getValue($container));
    }

    /**
     * Every message the stand-in refused, one line each: in the record file engage() named, else in this process.
     *
     * @return list<string>
     */
    public static function refused(): array
    {
        if (self::$record === null) {
            return self::$refused;
        }

        return is_file(self::$record) ? (file(self::$record, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
    }

    /**
     * A message the stand-in refused, kept: its subject, how many it was addressed to and the process that made it.
     *
     * @param string $subject    The message's subject.
     * @param int    $recipients How many it was addressed to, To, Cc and Bcc.
     */
    public static function refuse(string $subject, int $recipients): void
    {
        $line = 'a message refused, mail being off: \'' . str_replace(["\r", "\n"], ' ', mb_substr($subject, 0, 120)) . '\' to ' . $recipients
            . ' recipients, in ' . basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? 'php')) . ' (' . getmypid() . ')';

        if (self::$record === null) {
            self::$refused[] = $line;

            return;
        }

        file_put_contents(self::$record, $line . "\n", FILE_APPEND | LOCK_EX);
    }
}

/** The stand-in's mailers: each one Joomla's own, its sender as the site names it, refusing every message. */
final class MailOffMailers implements MailerFactoryInterface
{
    /**
     * @param Registry $configuration The site's configuration.
     */
    public function __construct(private readonly Registry $configuration)
    {
    }

    public function createMailer(?Registry $settings = null): MailerInterface
    {
        $configuration = new Registry($this->configuration);

        if ($settings !== null) {
            $configuration->merge($settings);
        }

        $mailer = new MailOffMail((bool) $configuration->get('throw_exceptions', true));
        $from = MailHelper::cleanLine((string) $configuration->get('mailfrom'));

        if (MailHelper::isEmailAddress($from)) {
            $mailer->setFrom($from, MailHelper::cleanLine((string) $configuration->get('fromname')), false);
        }

        return $mailer;
    }
}

/** A mailer that is told of every message and refuses it, as Joomla's mailer does with mail off. */
final class MailOffMail extends Mail
{
    public function Send()
    {
        MailOff::refuse(subject: (string) $this->Subject, recipients: \count($this->getToAddresses()) + \count($this->getCcAddresses()) + \count($this->getBccAddresses()));

        throw new MailDisabledException(MailDisabledException::REASON_USER_DISABLED, Text::_('JLIB_MAIL_FUNCTION_OFFLINE'), 500);
    }
}
