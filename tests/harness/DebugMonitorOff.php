<?php

/**
 * A suite does not keep every query of its run in memory on a site that debugs.
 *
 * WHY THIS EXISTS. With the site's debug on (Global Configuration, Debug System),
 * Joomla attaches its database debug monitor (Joomla\Database\Monitor\DebugMonitor)
 * when the database is first made. The monitor keeps every statement of the
 * process with its bound values and its call stack, for the debug bar. A suite
 * renders no debug bar, and a long one runs tens of thousands of statements: on a
 * debugging site the monitor grows until the process runs out of memory (a
 * payments suite died at 1.5 GB on the demo, 15 October 2026).
 *
 * WHAT IT DOES. It detaches Joomla's debug monitor from the site's database, once
 * the container exists. Nothing else changes: JDEBUG keeps the value Joomla gave it
 * from the configuration, and is never defined here (a suite that defined it after
 * Joomla printed a warning under maximum error reporting, which broke its session).
 * It detaches the DebugMonitor attached when it is called. Called where it is meant
 * to be (right after framework.php, or by watch() as soon as the container exists),
 * that is Joomla's own: a monitor a suite sets itself, to count or refuse statements
 * (some suites use a DebugMonitor of their own), is armed after this step and so is
 * never touched. Called later, it would detach any DebugMonitor attached then.
 *
 * WHO CALLS IT. CliSessionRow::watch(), the step the suites that start a session
 * take as soon as the container exists, calls it. Every other suite, gate and
 * runner calls it once, right after Joomla's includes/framework.php:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/DebugMonitorOff.php';
 *   \DebugMonitorOff::apply();
 *
 * A plugin's suite follows the same rule with the same two lines.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\Monitor\DebugMonitor;

final class DebugMonitorOff
{
    /**
     * Detach Joomla's database debug monitor, when the site debugs.
     *
     * @return bool True when a debug monitor was attached and is now detached;
     *              false when the site does not debug or no debug monitor is attached.
     *
     * @since  2.1.0
     */
    public static function apply(): bool
    {
        if (!\defined('JDEBUG') || !JDEBUG) {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        if (!$db->getMonitor() instanceof DebugMonitor) {
            // Under the default seal's watch (harness DefaultSeal), the debug monitor is the watch's to drop.
            return class_exists('DefaultSeal', false) && DefaultSeal::dropDebug($db);
        }

        $db->setMonitor(null);

        return true;
    }
}
