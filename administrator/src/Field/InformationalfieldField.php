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
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * The informational item fields, for a field page section to choose the one it shows: the XML's own options first
 * (the choice of none), then each informational field that is not archived or trashed, in the item fields' order, as
 * its name and its machine name. A stored field that is no longer among them stays selectable, named as such, so the
 * form shows what is stored and the save refuses it.
 *
 *   <field name="field_id" type="informationalfield" ... />
 *
 * @since  2.3.0
 */
class InformationalfieldField extends ListField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Informationalfield';

    /**
     * The options: the XML's, then the informational fields.
     *
     * @return object[]
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();
        $known = [];

        foreach (self::fields() as $id => $field) {
            $known[$id] = true;
            $options[] = HTMLHelper::_(
                'select.option',
                (string) $id,
                $field['name'] !== '' ? $field['name'] . ' (' . $field['field_name'] . ')' : $field['field_name'],
            );
        }

        $stored = (int) $this->value;

        if ($stored > 0 && !isset($known[$stored])) {
            $options[] = HTMLHelper::_('select.option', (string) $stored, Text::sprintf('COM_ALFA_PAGESECTION_FIELD_GONE', $stored));
        }

        return $options;
    }

    /**
     * The informational fields that are not archived or trashed, by id, each with its name in the administrator's
     * language and its machine name.
     *
     * @return array<int, array{name: string, field_name: string}>
     *
     * @since  2.3.0
     */
    public static function fields(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.field_name']))
            ->from($db->quoteName('#__alfa_item_fields', 'a'))
            ->where($db->quoteName('a.informational') . ' = 1')
            ->where($db->quoteName('a.state') . ' IN (0, 1)')
            ->order($db->quoteName('a.ordering') . ' ASC, ' . $db->quoteName('a.id') . ' ASC');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_item_fields',
            langPrimaryColumn: 'id_item_field',
            fields:            ['name'],
        );

        $out = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $out[(int) $row->id] = ['name' => trim((string) ($row->name ?? '')), 'field_name' => (string) $row->field_name];
        }

        return $out;
    }
}
