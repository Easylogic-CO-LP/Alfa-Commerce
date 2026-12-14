<?php

/**
 * A REPLY TO THE SHOP'S E-MAIL REACHES THE SHOP; THE E-MAIL IS SENT FROM JOOMLA'S OWN SENDER.
 *
 * The store e-mail (Options, Store contact email) is the Reply-To of every e-mail the shop sends, when it is set; the
 * From stays the site's own sender (Global Configuration, Server, Mail), so the site's mail authentication holds.
 *
 *   [SE1] ★ a staff message about an order, built by EmailService with Joomla's own mailer as a site makes it: the
 *         built message's From is Joomla's sender, its Reply-To the store e-mail with the store name.
 *   [SE2] no store e-mail, or one that is not an address: no Reply-To, the From the same.
 *   [SE3] ★ every e-mail of the package is built by the one EmailService::mailer(): Joomla's mailer is made there and
 *         nowhere else, and the status e-mail, its test send and the staff message all take theirs from it.
 *
 * Nothing is sent: the site's "send mail" is off in this process, so Joomla's mailer refuses the message after it is
 * built, as on a site with mail off; the message is then assembled, as a send assembles it, and read.
 *
 *   php tests/orders/store-email-reply-suite.php joomla=<a Joomla 6 docroot>
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Joomla\CMS\Language {
    // The words: each key as itself, a sentence with its values after it.
    final class Text
    {
        public static function _($key, $jsSafe = false, $interpretBackSlashes = true, $script = false): string
        {
            return (string) $key;
        }

        public static function sprintf($key, ...$values): string
        {
            return $key . ':' . implode('|', array_map('strval', $values));
        }
    }
}

namespace {
    PHP_SAPI === 'cli' or exit;

    define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    $loader = require $docroot . '/libraries/vendor/autoload.php';
    // The repository's root, or the installed component's administrator folder, which holds the tests.
    $root = \dirname(__DIR__, 2);
    $installed = !is_dir($root . '/administrator/src');
    // Where a file named by its place in the repository is: there, or where Joomla installs it.
    $path = static function (string $file) use ($root, $installed, $docroot): string {
        if (!$installed) {
            return $root . '/' . $file;
        }

        return match (true) {
            str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
            str_starts_with($file, 'site/') => $docroot . '/components/com_alfa/' . substr($file, \strlen('site/')),
            str_starts_with($file, 'api/') => $docroot . '/api/components/com_alfa/' . substr($file, \strlen('api/')),
            default => $root . '/' . $file,
        };
    };
    $loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $path('administrator/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Site\\', $path('site/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Api\\', $path('api/src'));
    \define('JPATH_ROOT', $docroot);
    \define('JPATH_ADMINISTRATOR', $docroot . '/administrator');
    \define('JPATH_SITE', $docroot);

    require_once $path('tests/harness/InstallCompare.php');

    use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
    use Joomla\CMS\Application\SiteApplication;
    use Joomla\CMS\Component\ComponentHelper;
    use Joomla\CMS\Component\ComponentRecord;
    use Joomla\CMS\Factory;
    use Joomla\CMS\Mail\Mail;
    use Joomla\CMS\Mail\MailerFactory;
    use Joomla\CMS\Mail\MailerFactoryInterface;
    use Joomla\CMS\Mail\MailerInterface;
    use Joomla\DI\Container;
    use Joomla\Registry\Registry;

    /** Joomla's own mailers, as a site makes them from its configuration; each one kept, to read what it built. */
    final class StoreEmailMailers implements MailerFactoryInterface
    {
        /** @var list<Mail> */
        private array $made = [];

        public function __construct(private readonly MailerFactory $joomla)
        {
        }

        public function createMailer(?Registry $settings = null): MailerInterface
        {
            $mailer = $this->joomla->createMailer($settings);

            if ($mailer instanceof Mail) {
                $this->made[] = $mailer;
            }

            return $mailer;
        }

        /** The mailers made since the last call, forgotten. @return list<Mail> */
        public function take(): array
        {
            [$made, $this->made] = [$this->made, []];

            return $made;
        }
    }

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

    // The site: its configuration, with mail off in this process; its mailers, Joomla's own.
    $siteConfiguration = new Registry([
        'mailonline' => 0, 'mailer' => 'mail', 'mailfrom' => 'noreply@shop.test', 'fromname' => 'Shop Site',
        'live_site' => 'https://shop.test', 'throw_exceptions' => 1,
    ]);
    $mailers = new StoreEmailMailers(new MailerFactory($siteConfiguration));
    $container = new Container();
    $container->share('config', static fn (): Registry => $siteConfiguration);
    $container->share(MailerFactoryInterface::class, static fn (): StoreEmailMailers => $mailers);
    Factory::$container = $container;
    $application = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
    (new \ReflectionProperty(\Joomla\Application\AbstractApplication::class, 'config'))->setValue($application, $siteConfiguration);
    Factory::$application = $application;
    // The request a site answers, which Joomla reads its address from.
    $_SERVER['HTTP_HOST'] = 'shop.test';
    $_SERVER['HTTPS'] = 'on';

    // The shop's Options as a site holds them.
    $shopOptions = static function (array $values): void {
        $record = new ComponentRecord();
        $record->enabled = 1;
        $record->setParams(new Registry($values));
        (new \ReflectionProperty(ComponentHelper::class, 'components'))->setValue(null, ['com_alfa' => $record]);
    };
    // A staff message sent with these Options: its outcome, and the message Joomla's mailer built, as a send builds it.
    $staffMessage = static function (array $values) use ($shopOptions, $mailers): array {
        $shopOptions($values);
        $mailers->take();
        $outcome = EmailService::sendStaffMessage(recipient: 'staff@shop.test', subject: 'Dispute on order 7', text: 'A card dispute.', orderId: 7, language: 'en-GB');
        $mail = $mailers->take()[0] ?? null;

        if ($mail === null) {
            return ['outcome' => $outcome[0], 'built' => 'no mailer was made'];
        }

        try {
            $mail->preSend();
        } catch (\Throwable $e) {
            return ['outcome' => $outcome[0], 'built' => 'threw ' . $e::class . ': ' . $e->getMessage()];
        }

        $headers = explode("\r\n\r\n", str_replace("\n", "\r\n", str_replace("\r\n", "\n", $mail->getSentMIMEMessage())), 2)[0];
        $header = static fn (string $name): ?string => preg_match('/^' . $name . ': (.*)$/mi', $headers, $match) === 1 ? trim($match[1]) : null;

        return [
            'outcome' => $outcome[0],
            'From' => $header('From'),
            'Reply-To' => $header('Reply-To'),
            'To' => $header('To'),
        ];
    };

    echo "A reply to the shop's e-mail reaches the shop\n" . str_repeat('=', 70) . "\n";

    echo "\nSE1 the store e-mail set\n";
    $check('[SE1] ★ the built message: From is Joomla\'s sender, Reply-To the store e-mail with the store name; nothing sent (mail off)', $staffMessage(['store_name' => 'Corner Shop', 'store_email' => 'orders@corner.test']), [
        'outcome' => EmailService::OUTCOME_FAILED, 'From' => 'Shop Site <noreply@shop.test>', 'Reply-To' => 'Corner Shop <orders@corner.test>', 'To' => 'staff@shop.test',
    ]);

    echo "\nSE2 no store e-mail\n";
    $check('[SE2] none set: no Reply-To, the From the same', $staffMessage(['store_name' => 'Corner Shop', 'store_email' => '']), [
        'outcome' => EmailService::OUTCOME_FAILED, 'From' => 'Shop Site <noreply@shop.test>', 'Reply-To' => null, 'To' => 'staff@shop.test',
    ]);
    $check('[SE2] one that is not an address: no Reply-To, the From the same', $staffMessage(['store_name' => 'Corner Shop', 'store_email' => 'orders at corner']), [
        'outcome' => EmailService::OUTCOME_FAILED, 'From' => 'Shop Site <noreply@shop.test>', 'Reply-To' => null, 'To' => 'staff@shop.test',
    ]);

    echo "\nSE3 one mailer for every e-mail\n";
    $made = [];

    foreach (array_merge(
        [$path('administrator/src'), $path('site/src'), $path('api/src')],
        array_column(InstallCompare::ownExtensions(root: $installed ? $docroot : $root, repository: !$installed), 'folder'),
    ) as $folder) {
        if (!is_dir($folder)) {
            continue;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && str_contains($source = (string) file_get_contents($file->getPathname()), 'createMailer(')) {
                $made[] = basename($file->getPathname()) . ' ' . substr_count($source, 'createMailer(');
            }
        }
    }

    $service = (string) file_get_contents($path('administrator/src/Service/Order/EmailService.php'));
    $check('[SE3] ★ Joomla\'s mailer is made in EmailService::mailer() alone, and the three e-mails it sends take theirs from it', [
        array_values(array_unique($made)),
        preg_match('/public static function mailer\(\): Mail\s*\{\s*\$mailer = Factory::getContainer\(\)->get\(MailerFactoryInterface::class\)->createMailer\(\);/', $service),
        substr_count($service, '$mailer = self::mailer();'),
    ], [['EmailService.php 1'], 1, 3]);

    echo "\nstore e-mail reply: {$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}
