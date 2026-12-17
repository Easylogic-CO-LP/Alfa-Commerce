<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Tools;

\defined('_JEXEC') or die;

use RuntimeException;

/**
 * A tool's own answer that it did not finish its work, in the words it gave (ExecuteToolActionEvent::setError()): the
 * REST API answers it 409. The tool may have done part of the work, so nothing is added to its words; a tool that may
 * not run at all is refused with a {@see \Alfa\Component\Alfa\Administrator\Service\RefusedException}.
 *
 * @since  3.0.0
 */
final class ToolRefusedException extends RuntimeException
{
}
