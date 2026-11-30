<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionType;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * The shop's page sections, for a product's section to say which one it replaces: the XML's own options first (the
 * choice of none, a section of its own), then each page section in the order the product page shows them, as its
 * title and its key, the title in the administrator's language (a section without one is named by its field or its
 * block). A section that is not published says so. A trashed section is offered only when the row names it already.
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
     * @var list<array{id: int, key: string, state: int, title: string}>|null
     * @since  2.3.0
     */
    private static ?array $sections = null;

    /**
     * The options: the XML's, then the page sections.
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

        foreach (self::sections() as $section) {
            if ($section['state'] === -2 && $section['id'] !== $stored) {
                continue;
            }

            $known = $known || $section['id'] === $stored;
            $text = $section['title'] . ' (' . $section['key'] . ')';
            $options[] = HTMLHelper::_(
                'select.option',
                (string) $section['id'],
                $section['state'] === 1 ? $text : Text::sprintf('COM_ALFA_ITEM_SECTION_NOT_PUBLISHED', $text),
            );
        }

        if ($stored > 0 && !$known) {
            $options[] = HTMLHelper::_('select.option', (string) $stored, Text::sprintf('COM_ALFA_ITEM_SECTION_GONE', $stored));
        }

        return $options;
    }

    /**
     * Every page section in its order: id, key, state and the title it is named by. Read once per request.
     *
     * @return list<array{id: int, key: string, state: int, title: string}>
     *
     * @since  2.3.0
     */
    private static function sections(): array
    {
        if (self::$sections !== null) {
            return self::$sections;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.section_key', 'a.type', 'a.field_id', 'a.state']))
            ->from($db->quoteName(PageSectionRecords::TABLE, 'a'))
            ->order($db->quoteName('a.ordering') . ' ASC, ' . $db->quoteName('a.id') . ' ASC');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     PageSectionRecords::TABLE,
            langPrimaryColumn: PageSectionRecords::LANG_PK,
            fields:            ['title'],
        );

        $rows = $db->setQuery($query)->loadObjectList() ?: [];
        $fields = $rows === [] ? [] : InformationalfieldField::fields();
        $out = [];

        foreach ($rows as $row) {
            $type = PageSectionType::tryOf((string) $row->type) ?? PageSectionType::Text;
            $title = trim((string) ($row->title ?? ''));

            if ($title === '') {
                $title = $type === PageSectionType::Field
                    ? (string) ($fields[(int) $row->field_id]['name'] ?? '')
                    : Text::_($type->text());
            }

            $out[] = [
                'id' => (int) $row->id,
                'key' => (string) $row->section_key,
                'state' => (int) $row->state,
                'title' => $title,
            ];
        }

        return self::$sections = $out;
    }
}
