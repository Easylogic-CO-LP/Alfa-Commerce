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
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * The products the Stock alerts list filters by: those somebody asked about, by name, never every product of the shop.
 *
 * @since  2.3.0
 */
class StockalertproductField extends ListField
{
    /**
     * The field type.
     *
     * @var string
     *
     * @since  2.3.0
     */
    protected $type = 'stockalertproduct';

    /**
     * The empty option plus one per product with a request, by name.
     *
     * @return array The option set.
     *
     * @since  2.3.0
     */
    protected function getOptions(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('i.id'))
            ->from($db->quoteName('#__alfa_items', 'i'))
            ->where($db->quoteName('i.id') . ' IN (SELECT ' . $db->quoteName('id_item') . ' FROM ' . $db->quoteName(StockAlerts::TABLE) . ')');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'i',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_items',
            langPrimaryColumn: 'id_item',
            fields:            ['name'],
        );

        $query->order($db->quoteName('name') . ' ASC, ' . $db->quoteName('i.id') . ' ASC');
        $options = [HTMLHelper::_('select.option', '', Text::_('COM_ALFA_STOCKALERTS_FILTER_PRODUCT'))];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $options[] = HTMLHelper::_('select.option', (int) $row->id, (string) $row->name !== '' ? (string) $row->name : '#' . (int) $row->id);
        }

        return array_merge(parent::getOptions(), $options);
    }
}
