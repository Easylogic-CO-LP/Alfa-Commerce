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
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\Database\DatabaseInterface;

/**
 * How many published products a page section's categories reach, as the form holds them (the layout pagesection.reach),
 * less the products that hide it on their Sections tab: Shown on 128 products, or, while its Placement is Not shown
 * automatically, that it applies to them and shows only where its code is put. Which of the two shows follows the
 * Placement on the form at once, by the form's own stylesheet (:has()), so a change of placement needs no request. The
 * toolbar's Reach lists the products of the saved section. It posts nothing; the form asks for it again when the
 * categories change (the task pagesection.variables).
 *
 *   <field name="reach" type="sectionreach" filter="unset" ... />
 *
 * @since  2.3.0
 */
class SectionreachField extends FormField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Sectionreach';

    /**
     * The data of the layout pagesection.reach for a section and the categories the form holds.
     *
     * @param int $id The section, 0 while it is new.
     * @param list<int> $categories The categories it applies to.
     * @param bool $withSubcategories Whether they reach their subcategories.
     * @param list<int> $excluded The categories it is not shown in.
     *
     * @return array{count: int, saved: bool, changed: bool}
     *
     * @since  2.3.0
     */
    public static function reachData(int $id, array $categories, bool $withSubcategories, array $excluded): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $ids = static function (array $values): array {
            $values = array_values(array_unique(array_filter(array_map('intval', $values), static fn (int $value): bool => $value > 0)));
            sort($values);

            return $values;
        };
        $categories = $ids($categories);
        $excluded = $ids($excluded);
        $stored = PageSectionRecords::storedReach(db: $db, id: $id);

        return [
            'count' => PageSectionRecords::reachCount(db: $db, sectionId: $id, categories: $categories, withSubcategories: $withSubcategories, excluded: $excluded),
            'saved' => $id > 0,
            'changed' => $categories !== $ids($stored['categories'])
                || ($categories !== [] && $withSubcategories !== $stored['with_subcategories'])
                || $excluded !== $ids($stored['excluded']),
        ];
    }

    /**
     * The count, drawn by the layout pagesection.reach.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        // The sentence the Placement asks for: Shown on, or applies to and shows only where its code is put.
        $wa = Factory::getApplication()->getDocument()->getWebAssetManager();

        if (!$wa->assetExists('style', 'com_alfa.inline.section-reach')) {
            $manual = 'select[name="jform[placement]"] option[value="' . PageSectionPlacement::Manual->value . '"]:checked';
            $wa->addInlineStyle(
                'form:has(' . $manual . ') [data-reach-shown], form:not(:has(' . $manual . ')) [data-reach-applies] { display: none; }',
                ['name' => 'com_alfa.inline.section-reach'],
            );
        }

        return '<div data-section-reach>' . LayoutHelper::render('pagesection.reach', self::reachData(
            id: (int) $this->form->getValue('id'),
            categories: (array) $this->form->getValue('categories'),
            withSubcategories: (string) ($this->form->getValue('with_subcategories') ?? '1') !== '0',
            excluded: (array) $this->form->getValue('excluded_categories'),
        ), null, ['component' => 'com_alfa', 'client' => 1]) . '</div>';
    }
}
