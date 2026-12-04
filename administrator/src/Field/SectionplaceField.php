<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;

/**
 * The place on the product page of the page section a product's section row replaces, as text: a row that replaces one
 * is shown in that section's place, so it has no place of its own to choose. The row's picker
 * ({@see PagesectionsField}) is followed as it changes, by the stylesheet alone: the field holds the place of each
 * section the picker offers, and the page shows the one whose choice is selected in the same row.
 *
 *   the row replaces Delivery, placed Under the price  -> Under the price
 *   it is changed to Warranty, placed with the sections -> With the sections under the product
 *
 *   <field name="replaced_place" type="sectionplace" picker="page_section_id" showon="page_section_id!:0" .../>
 *
 * Posts nothing.
 *
 * @since  2.3.0
 */
class SectionplaceField extends FormField
{
    /**
     * The form field type.
     *
     * @var string
     * @since 2.3.0
     */
    protected $type = 'Sectionplace';

    /**
     * Whether the page has the stylesheet rules already: one set serves every row, the rows added later too.
     *
     * @since 2.3.0
     */
    private static bool $styled = false;

    /**
     * The place of each page section the picker offers, one shown at a time.
     *
     * @return string
     *
     * @since 2.3.0
     */
    protected function getInput()
    {
        $places = PagesectionsField::placements();
        $picker = (string) ($this->element['picker'] ?? 'page_section_id');
        $html = '<div class="section-place form-control-plaintext">';

        foreach ($places as $id => $placement) {
            $html .= '<span data-place-of="' . (int) $id . '">' . htmlspecialchars(Text::_($placement->text()), ENT_QUOTES, 'UTF-8') . '</span>';
        }

        if (!self::$styled && $places !== []) {
            self::$styled = true;
            $css = '.section-place > [data-place-of] { display: none; }';

            foreach (array_keys($places) as $id) {
                $css .= "\n.subform-repeatable-group:has(select[name\$=\"[" . $picker . ']"] option[value="' . (int) $id . '"]:checked) .section-place > [data-place-of="' . (int) $id . '"] { display: inline; }';
            }

            Factory::getApplication()->getDocument()->getWebAssetManager()->addInlineStyle($css);
        }

        return $html . '</div>';
    }
}
