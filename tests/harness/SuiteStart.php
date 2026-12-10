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
 * never sent. It waits for Joomla's container: the first class PHP loads once the container stands, before anything can
 * reach the mailer, engages MailOff (tests/harness/MailOff.php), whose stand-in refuses every message as Joomla does with
 * mail off and records it. A process that never boots Joomla is left as it is but for OutboundOff, which sends nothing
 * there either. A file the server's own configuration prepended before is run first.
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

    $atContainer = static function () use (&$atContainer): void {
        if (!class_exists(\Joomla\CMS\Factory::class, false) || \Joomla\CMS\Factory::$container === null) {
            return;
        }

        spl_autoload_unregister($atContainer);
        require_once __DIR__ . '/MailOff.php';
        MailOff::engage();
    };

    spl_autoload_register($atContainer, true, true);
})();
