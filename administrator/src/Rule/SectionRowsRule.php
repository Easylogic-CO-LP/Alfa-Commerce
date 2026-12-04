<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Rule;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use SimpleXMLElement;
use UnexpectedValueException;

/**
 * A product's list of page sections saves only rows the page can show. A row of its own with a body needs a title in
 * the shop's default language, the one every other language falls back to: the product page leaves a section without a
 * title out, so a row saved without one would be kept and never seen. A row that replaces a page section needs that
 * section to exist, and only one row may replace it: the page has one place for it. A row of its own takes a place on
 * the page the page has (PageSectionPlacement). The save is refused instead, naming each such row by its place in the
 * list.
 *
 * From the form and from the REST resource alike, since the rule travels with the field:
 *
 *     <field name="sections" type="subform" multiple="true" validate="SectionRows" ...>
 *
 * @see ItemSections::untitledRows(), ItemSections::refusedReplacements() and ItemSections::refusedPlacements() for the
 *      judgement.
 *
 * @since  2.3.0
 */
class SectionRowsRule extends FormRule
{
    /**
     * @param SimpleXMLElement $element The field element.
     * @param mixed $value The posted rows.
     * @param string $group The field group.
     * @param Registry $input The whole posted data.
     * @param Form $form The form.
     *
     * @return bool True when every row can be shown.
     *
     * @throws UnexpectedValueException Naming the rows that cannot.
     *
     * @since  2.3.0
     */
    public function test(SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $label = Text::_((string) $element['label']);
        $untitled = ItemSections::untitledRows(posted: $value);

        if ($untitled !== []) {
            $code = MultilingualHelper::getDefaultLanguageCode();
            $language = (string) (LanguageHelper::getLanguages('lang_code')[$code]->title ?? $code);

            throw new UnexpectedValueException(Text::sprintf('COM_ALFA_SECTION_ROWS_NEED_TITLE', $label, implode(', ', $untitled), $language));
        }

        $refused = ItemSections::refusedReplacements(posted: $value);

        if ($refused !== []) {
            throw new UnexpectedValueException(Text::sprintf('COM_ALFA_SECTION_ROWS_REPLACE_REFUSED', $label, implode(', ', $refused)));
        }

        $misplaced = ItemSections::refusedPlacements(posted: $value);

        if ($misplaced !== []) {
            throw new UnexpectedValueException(Text::sprintf('COM_ALFA_SECTION_ROWS_PLACEMENT_REFUSED', $label, implode(', ', $misplaced)));
        }

        return true;
    }
}
