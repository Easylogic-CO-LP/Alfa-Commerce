<?php

/**
 * TEST ONLY: the watch DefaultSeal puts on a driver of the site's MySQL (tests/harness/DefaultSeal.php): the record's
 * step before each statement, then the monitor the driver had.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Joomla\Database\QueryMonitorInterface;

final class DefaultSealWatch implements QueryMonitorInterface
{
    /**
     * @param QueryMonitorInterface|null $inner The monitor the driver had (Joomla's debug monitor, a site that debugs).
     */
    public function __construct(public ?QueryMonitorInterface $inner)
    {
    }

    /**
     * @param string     $sql         The statement, its prefix replaced.
     * @param array|null $boundParams Its bound values.
     */
    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        DefaultSeal::statement($sql);
        $this->inner?->startQuery($sql, $boundParams);
    }

    /** The statement ran. */
    public function stopQuery(): void
    {
        $this->inner?->stopQuery();
    }
}
