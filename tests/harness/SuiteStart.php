<?php

/**
 * TEST ONLY: what every PHP process of a suite runs first: mail off and webhooks' requests off, whatever the suite does.
 *
 * WHY THIS EXISTS. A suite that places an order, changes its status or raises a staff notice makes the product hand a
 * message to the site's mailer, and on a site whose mail is on the message leaves: the demo's mail log once held 303
 * messages of test runs, addressed to the shop's own address. A process that runs the outbound feed's delivery would
 * post to a webhook's address the same way. Calling a stop in each suite left most suites out.
 *
 * WHAT IT DOES. PHP runs this file before the suite's own script (auto_prepend_file), and before the script of every PHP
 * process the suite starts, its workers and its REST requests among them: SuiteRun names it in an ini file of its own,
 * which PHP_INI_SCAN_DIR adds to PHP's own (tests/harness/SuiteRun.php). It loads OutboundOff
 * (tests/harness/OutboundOff.php) at once, before any class of the product: a webhook's request is then recorded and
 * never sent. It waits for Joomla's container with Joomla's configuration in it: the first class PHP loads once they
 * stand, before anything can reach the mailer, engages MailOff (tests/harness/MailOff.php), whose stand-in refuses every
 * message as Joomla does with mail off and records it, and attaches the default seal's record to the site's database
 * driver where the runner names a record (tests/harness/DefaultSeal.php). The loader that waits stays registered and
 * answers no class: it only looks, and once MailOff is engaged it returns at once (a loader that took itself off while
 * PHP was asking it would make PHP skip the next loader for that class, which then is not found). A process whose
 * Joomla\CMS\Factory is a suite's stand-in, or whose container holds no configuration, has no Joomla mailer to stop: it
 * says so in one line, once, and runs on. A process that never boots Joomla is left as it is but for OutboundOff,
 * which sends nothing there either. A file the server's own configuration prepended before is run first.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

if (PHP_SAPI !== 'cli') {
    return;
}

(static function (): void {
    $earlier = getenv('ALFA_MAIL_OFF_EARLIER');

    if (\is_string($earlier) && $earlier !== '' && is_file($earlier)) {
        require_once $earlier;
    }

    require_once __DIR__ . '/OutboundOff.php';

    $engaged = false;
    $said = false;
    $recording = false;
    // Never answers a class: it looks whether Joomla's container stands with its configuration, and engages MailOff
    // the first time it does; from then on it returns at once. It stays registered (the header).
    $atContainer = static function (string $class) use (&$engaged, &$said, &$recording): void {
        if ($engaged) {
            // The site's driver, made since: the default seal's record watches it before its first statement.
            if ($recording) {
                DefaultSeal::look();
            }

            return;
        }

        // Joomla's configuration being built: its service loads JConfig from the site's configuration.php, and asks
        // whether the class exists once it has named its file. Engaging here would build the configuration again from
        // inside the loading of JConfig, and PHP loads no class from inside its own loading: the class would not exist,
        // and the service would stop the process (build 87, own-product OP2). The next class engages.
        if (strcasecmp(ltrim($class, '\\'), 'JConfig') === 0 || !class_exists(\Joomla\CMS\Factory::class, false)) {
            return;
        }

        $factory = new \ReflectionClass(\Joomla\CMS\Factory::class);
        $container = $factory->hasProperty('container') && $factory->getProperty('container')->isStatic()
            ? $factory->getProperty('container')->getValue()
            : false;

        if ($container === null) {
            return;
        }

        // Joomla's libraries not booted (Composer's loader alone, no JLoader): its configuration service names the site's
        // configuration.php through JLoader, so engaging would stop the process (build 88, savings-percent: "Class
        // JLoader not found"). Said once, and the next class looks again, as Joomla may boot later.
        $booted = class_exists('JLoader', false);

        if (!$container instanceof \Joomla\DI\Container || !$container->has('config') || !$booted) {
            if (!$said) {
                $said = true;
                fwrite(STDERR, 'MailOff was not engaged in this process: ' . match (true) {
                    $container === false => 'its Joomla\CMS\Factory is a stand-in, with no Joomla container',
                    !$booted => 'Joomla\'s libraries are not booted (no JLoader)',
                    default => 'its container holds no Joomla configuration',
                } . ', so it has no Joomla mailer to stop.' . "\n");
            }

            return;
        }

        $engaged = true;
        require_once __DIR__ . '/MailOff.php';
        MailOff::engage();
        // The default seal's record, where the runner names one: the site's driver watched from when it is made.
        require_once __DIR__ . '/DefaultSeal.php';
        $recording = DefaultSeal::attach($container);
    };

    spl_autoload_register($atContainer, true, true);
})();
