<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service;

\defined('_JEXEC') or die;

use RuntimeException;

/**
 * A list's Batch its model refused before writing anything, each value refused at its field of the Batch dialog.
 *
 * Set as the model's error (AlfaAdminModel::batch()): the back office prints the message after Joomla's "Batch process
 * failed", and the REST API answers 422 with each refusal at its pointer (/batch/<field>...).
 *
 * @since  2.3.0
 */
final class BatchRefusedException extends RuntimeException
{
    /**
     * @param list<Refusal> $refusals The values refused, each at its pointer in the posted batch.
     *
     * @since  2.3.0
     */
    public function __construct(public readonly array $refusals)
    {
        // The back office prints messages as HTML: a pointer can carry a key the request made up.
        parent::__construct(htmlspecialchars(implode(' ', array_map(static fn (Refusal $refusal): string => $refusal->placed(), $refusals)), ENT_QUOTES, 'UTF-8'));
    }
}
