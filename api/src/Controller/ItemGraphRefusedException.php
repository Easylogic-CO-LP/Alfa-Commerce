<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

/**
 * A product's write with its graph refused, nothing saved: the refusals the answer names, each with its JSON pointer
 * ({@see RefusalsException}, whose answer it is).
 *
 * @since  2.3.0
 */
final class ItemGraphRefusedException extends RefusalsException
{
}
