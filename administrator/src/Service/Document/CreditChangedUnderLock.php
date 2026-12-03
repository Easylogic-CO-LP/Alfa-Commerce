<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Document;

\defined('_JEXEC') or die;

use RuntimeException;

/**
 * A credit note's credit that came out another size under the order lock than the one it was answered at
 * (onDocumentBeforeIssue): the order changed in between.
 *
 * Thrown inside the issuing envelope, so the issue rolls back, and caught by OrderDocumentIssue::issue(), which answers
 * the credit again at the size it carries. When the credit keeps changing, the issue gives up with the refusal it
 * carries, the operator's sentence COM_ALFA_CORRECTION_REASON_PREVIEW_CHANGED.
 *
 * @internal Thrown and caught inside OrderDocumentIssue::issue() only.
 *
 * @since  2.3.0
 */
final class CreditChangedUnderLock extends RuntimeException
{
    /**
     * @param array $draft The credit note's draft at the size the lock found, header included.
     * @param DocumentRefusedException $refusal What the issue answers when it gives up.
     *
     * @since  2.3.0
     */
    public function __construct(
        public readonly array $draft,
        public readonly DocumentRefusedException $refusal,
    ) {
        parent::__construct($refusal->getMessage(), 0, $refusal);
    }
}
