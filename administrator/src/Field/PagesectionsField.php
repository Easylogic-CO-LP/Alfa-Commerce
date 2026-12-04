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
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTexts;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionVariables;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * The shop's page sections, for a product's section to say which one it replaces: the XML's own options first (the
 * choice of none, a section of its own), then each page section in the order the product page shows them, as its
 * title and its key, the title in the administrator's language (a section without one is named by its one variable,
 * Shipping methods for {ashipping}, else by its key). A section that is not published says so. A trashed section is offered only when the row names it already.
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
     * @var list<array{id: int, key: string, state: int, title: string, placement: PageSectionPlacement}>|null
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
     * Every page section in its order: id, key, state, the title it is named by and its place on the product page.
     * Read once per request.
     *
     * @return list<array{id: int, key: string, state: int, title: string, placement: PageSectionPlacement}>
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
            ->select($db->quoteName(['a.id', 'a.section_key', 'a.state', 'a.placement']))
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
        $untitled = array_map(
            static fn (object $row): int => (int) $row->id,
            array_filter($rows, static fn (object $row): bool => trim((string) ($row->title ?? '')) === ''),
        );
        $texts = SectionTexts::of(db: $db, table: PageSectionRecords::TABLE, langPk: PageSectionRecords::LANG_PK, ids: $untitled);
        $out = [];

        foreach ($rows as $row) {
            // A section without a title is named by its one variable (Shipping methods), else by its key.
            $title = trim((string) ($row->title ?? ''));
            $body = (string) ($texts[(int) $row->id]['default_body'] ?? '');
            $title = $title !== '' ? $title : ($body !== '' ? SectionVariables::untitled(db: $db, body: $body) : '');
            $title = $title !== '' ? $title : (string) $row->section_key;

            $out[] = [
                'id' => (int) $row->id,
                'key' => (string) $row->section_key,
                'state' => (int) $row->state,
                'title' => $title,
                'placement' => PageSectionPlacement::of((string) $row->placement),
            ];
        }

        return self::$sections = $out;
    }
}
