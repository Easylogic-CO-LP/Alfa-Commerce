<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {ashipping} variable in a text: the shipping methods that apply, drawn by tokens/methods.php, which the payment and the
 * shipping variables share. Override this file for the shipping variable alone, or tokens/methods.php for both.
 *
 * Overridable as html/layouts/com_alfa/tokens/ashipping.php.
 *
 * @var array $displayData As tokens/methods.php reads it.
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\Layout;

echo Layout::render('tokens.methods', $displayData);
