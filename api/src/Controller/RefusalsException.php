<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * A write refused, nothing saved: the refusals the answer names, each with its JSON pointer, answered by the
 * controller's one answer of refusals (AnswersFromServices::refuse(), from HasApiGuards::execute()). A refused save,
 * so a caller that does not answer the refusals one by one answers it as Joomla answers a refused save.
 *
 * @since  2.3.0
 */
class RefusalsException extends Save
{
    /**
     * @param list<Refusal> $refusals The refusals, the first one's status the answer's.
     *
     * @since  2.3.0
     */
    public function __construct(public readonly array $refusals)
    {
        parent::__construct(implode(' ', array_map(static fn (Refusal $refusal): string => $refusal->placed(), $refusals)), $refusals[0]->status ?? Refusal::INVALID);
    }
}
