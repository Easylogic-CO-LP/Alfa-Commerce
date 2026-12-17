<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * What the Unlock of a list did to the selected records (AlfaAdminModel::unlock()), and the one sentence said of it, by
 * the list and by the REST API: how many were unlocked, how many another user keeps locked, and what stopped it.
 *
 * @since  3.0.0
 */
final readonly class ListUnlock
{
    /**
     * @param int $released How many records were locked and are released now.
     * @param list<int> $held The records another user has open, still locked.
     * @param string $refused Why it stopped, or was refused; '' when it went through every record.
     *
     * @since  3.0.0
     */
    public function __construct(
        public int $released = 0,
        public array $held = [],
        public string $refused = '',
    ) {
    }

    /**
     * Whether every selected record is unlocked now.
     *
     * @since  3.0.0
     */
    public function complete(): bool
    {
        return $this->held === [] && $this->refused === '';
    }

    /**
     * Whether it was refused: nothing was unlocked, and something stood in the way.
     *
     * @since  3.0.0
     */
    public function failed(): bool
    {
        return $this->released === 0 && !$this->complete();
    }

    /**
     * What is said of it. With nothing in the way the number is said also when it is none.
     *
     * @param string $textPrefix The list's prefix of its messages (COM_ALFA_ORDERS speaks of orders).
     *
     * @since  3.0.0
     */
    public function sentence(string $textPrefix): string
    {
        return implode(' ', array_filter([
            $this->failed() ? '' : Text::plural($textPrefix . '_N_ITEMS_CHECKED_IN', $this->released),
            $this->held === [] ? '' : Text::plural('COM_ALFA_UNLOCK_HELD_BY_ANOTHER', \count($this->held)),
            $this->refused === '' ? '' : Text::sprintf('COM_ALFA_UNLOCK_FAILED', $this->refused),
        ]));
    }
}
