<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Stored;

\defined('_JEXEC') or die;

/**
 * What one step of a stored result's job did: where the next step goes on from, the units it walked, whether the run
 * is at its end, the finding rows it found by section, and the facts it learnt of a section (its count, when the
 * section is counted in one statement rather than by its rows).
 *
 * @since  2.3.0
 */
final class StoredStep
{
    /**
     * @param array<string, mixed> $state Where the next step goes on from: the job's own state, kept in the checkpoint.
     * @param int $units The units this step walked.
     * @param bool $done Whether this was the last step: the result is kept with it.
     * @param array<string, list<array>> $rows The finding rows found, by section, in each section's order.
     * @param array<string, array<string, mixed>> $sections Facts of a section, merged into what the summary says of it.
     *
     * @since  2.3.0
     */
    public function __construct(
        public readonly array $state,
        public readonly int $units,
        public readonly bool $done = false,
        public readonly array $rows = [],
        public readonly array $sections = [],
    ) {
    }
}
