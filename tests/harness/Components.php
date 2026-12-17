<?php

/**
 * TEST ONLY: Joomla's components as a suite sets them in memory, the one way it does.
 *
 * Joomla reads its components' records (ComponentHelper's) from the extensions table once, and keeps them: a suite that
 * runs with no database, or that wants a component's settings of its own, puts the records there itself. set() is the
 * one place that writes them; a suite on a run of its own tables sets them through IsolatedRun::components(), which adds
 * the run's own upload folder and download store to the component's settings first and calls set().
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/Components.php';
 *   Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;

final class Components
{
    /**
     * Joomla's components, in memory: the records given, keyed by their option, in place of every one Joomla read or
     * would read.
     *
     * @param array<string, ComponentRecord> $records The records, keyed by option ('com_alfa', 'com_content').
     */
    public static function set(array $records): void
    {
        (new \ReflectionProperty(ComponentHelper::class, 'components'))->setValue(null, $records);
    }
}
