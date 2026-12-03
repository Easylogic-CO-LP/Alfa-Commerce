<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;

/**
 * How many published products a page section's categories reach, as the form holds them (the layout pagesection.reach):
 * Shown on 128 products, with a link to them in the products list once saved. It posts nothing; the form asks for it
 * again when the categories change (the task pagesection.variables).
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
     * @return array{count: int, list: string, changed: bool}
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
            'count' => PageSectionRecords::reachCount(db: $db, categories: $categories, withSubcategories: $withSubcategories, excluded: $excluded),
            'list' => $id > 0 ? Route::_('index.php?option=com_alfa&view=items&filter[page_section]=' . $id . '&filter[state]=1', false) : '',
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
        return '<div data-section-reach>' . LayoutHelper::render('pagesection.reach', self::reachData(
            id: (int) $this->form->getValue('id'),
            categories: (array) $this->form->getValue('categories'),
            withSubcategories: (string) ($this->form->getValue('with_subcategories') ?? '1') !== '0',
            excluded: (array) $this->form->getValue('excluded_categories'),
        ), null, ['component' => 'com_alfa', 'client' => 1]) . '</div>';
    }
}
