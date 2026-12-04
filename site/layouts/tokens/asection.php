<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {asection} code in a product's text: the section placed Not shown automatically that it names, where the text
 * writes the code, as the small block a section placed elsewhere is drawn in (item/section_block, its place code), so
 * an override of that block draws these too. Drawn only when the section applies to the product and shows something:
 * otherwise the code prints nothing. A presenter: PageSections chose the section and drew its text.
 *
 * Overridable as html/layouts/com_alfa/tokens/asection.php.
 *
 * @var array{section: array{key: string, title: string, body: string, source: string}} $displayData
 *      section  The section: its key (164, or own-5 for the product's own section), its title in the page's language,
 *               its text drawn (HTML), and whose text it is (general, or product for the product's own).
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\Layout;

echo Layout::render('item.section_block', ['section' => (array) ($displayData['section'] ?? []), 'slot' => 'code']);
