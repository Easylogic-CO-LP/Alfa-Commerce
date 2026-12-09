<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * The shop's page sections, for a product's section to say which one it replaces: the XML's own options first (the
 * choice of none, a section of its own), then each page section in the order the product page shows them, as its
 * title and its key, the title in the administrator's language (a section without one is named by its one variable,
 * Shipping methods for {ashipping}, else by its key).
 *
 * The sections are listed by the one rule of the record pickers (RecordPickerPolicy, PageSectionRecords::pickerReason()):
 * an unpublished one or one outside its dates marked; an archived or trashed one only while the row names it, marked;
 * and, while the product's categories are known (product_categories, handed by ItemsectionsField: the categories the
 * product has as saved), one whose categories do not reach the product marked and drawn disabled, since a row stands in
 * the place of a section only where the product shows it. A row that names such a section already keeps it: it applies
 * again by itself once the product's categories reach the section.
 *
 *   <field name="page_section_id" type="pagesections" filter="integer" ...>
 *       <option value="0">...</option>
 *   </field>
 *
 * @since  2.3.0
 */
class PagesectionsField extends ListField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Pagesections';

    /**
     * The sections read in this request: the field draws once per row of the product's list.
     *
     * @var list<array{id: int, key: string, state: int, publish_up: string|null, publish_down: string|null, categories: list<int>, with_subcategories: bool, excluded: list<int>, name: string, placement: PageSectionPlacement}>|null
     * @since  2.3.0
     */
    private static ?array $sections = null;

    /**
     * The options: the XML's, then the page sections the rule lists, each marked by its reason, one that may not be
     * chosen disabled.
     *
     * @return object[]
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();
        $stored = (int) $this->value;
        $known = false;
        $categories = isset($this->element['product_categories'])
            ? array_values(array_filter(array_map('intval', explode(',', (string) $this->element['product_categories'])), static fn (int $id): bool => $id > 0))
            : null;
        $now = ActiveDateCondition::now();

        foreach (self::sections() as $section) {
            $held = $section['id'] === $stored;
            $reason = PageSectionRecords::pickerReason(section: $section, categoryIds: $categories, now: $now);

            if (!RecordPickerPolicy::lists(reason: $reason, held: $held)) {
                continue;
            }

            $known = $known || $held;
            $options[] = HTMLHelper::_(
                'select.option',
                (string) $section['id'],
                RecordPickerPolicy::label(text: $section['name'], reason: $reason),
                'value',
                'text',
                !RecordPickerPolicy::choosable(reason: $reason, held: $held),
            );
        }

        if ($stored > 0 && !$known) {
            $options[] = HTMLHelper::_('select.option', (string) $stored, Text::sprintf('COM_ALFA_ITEM_SECTION_GONE', $stored));
        }

        return $options;
    }

    /**
     * The place on the product page of each page section, by its id: where a product's section that replaces it is
     * shown ({@see SectionplaceField} says it on the row). Read with the choices, once per request.
     *
     * @return array<int, PageSectionPlacement>
     *
     * @since  2.3.0
     */
    public static function placements(): array
    {
        return array_column(self::sections(), 'placement', 'id');
    }

    /**
     * Every page section in its order, whatever its state: as PageSectionRecords::every() reads it, with the name it is
     * listed by (PageSectionRecords::pickerNames()) and its place on the product page. Read once per request.
     *
     * @return list<array{id: int, key: string, state: int, publish_up: string|null, publish_down: string|null, categories: list<int>, with_subcategories: bool, excluded: list<int>, name: string, placement: PageSectionPlacement}>
     *
     * @since  2.3.0
     */
    private static function sections(): array
    {
        if (self::$sections !== null) {
            return self::$sections;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $names = PageSectionRecords::pickerNames(db: $db);
        $out = [];

        foreach (PageSectionRecords::every(db: $db) as $section) {
            $out[] = ['name' => $names[$section['id']] ?? $section['key'], 'placement' => PageSectionPlacement::of($section['placement'])] + $section;
        }

        return self::$sections = $out;
    }
}
