<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Model;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper as AdminAlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ItemModel as BaseItemModel;
use Joomla\CMS\Router\Route;
use Joomla\Database\ParameterType;

/**
 * Manufacturer model
 *
 * @since  1.0.0
 */
class ManufacturerModel extends BaseItemModel
{
    public $_item;
    protected $_context = 'com_alfa.manufacturer';

    /**
     * Method to auto-populate the model state.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     *
     * @throws Exception
     * @since  1.0.0
     */
    protected function populateState(): void
    {
        $app = Factory::getApplication();

        $id = RequestScalar::int($app->getInput(), 'id', 0);
        $this->setState('manufacturer.id', $id);

        parent::populateState();
    }

    /**
     * Get manufacturer item. A manufacturer is shown when it is published: it carries no access level, so a published
     * one is one every visitor may see. Whoever may edit manufacturers also sees an unpublished one, as the list of
     * manufacturers shows it to them. One that is not shown, or does not exist, is refused with a 404, as a product
     * that is not published is by its own page.
     *
     * @param int|null $pk Manufacturer ID
     *
     * @return object|false Manufacturer object, or false on an error other than not found
     *
     * @throws Exception 404 when the manufacturer is not published or does not exist.
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        $pk = (!empty($pk)) ? $pk : (int) $this->getState('manufacturer.id');

        // Return cached
        if (isset($this->_item[$pk])) {
            return $this->_item[$pk];
        }

        try {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select('a.*')
                ->from($db->quoteName('#__alfa_manufacturers', 'a'));

            // Resolve translatable fields in the active language (current ->
            // default -> '') from the per-language tables. No main-table fallback.
            MultilingualHelper::addMultilingualJoinToQuery(
                query:             $query,
                mainAlias:         'a',
                mainPrimaryColumn: 'id',
                langTableBase:     '#__alfa_manufacturers',
                langPrimaryColumn: 'id_manufacturer',
                fields:            ['name', 'alias', 'desc', 'meta_title', 'meta_desc'],
            );

            $query->where($db->quoteName('a.id') . ' = :pk')
                ->bind(':pk', $pk, ParameterType::INTEGER)
                ->where($db->quoteName('a.state') . ' IN ' . (AdminAlfaHelper::can(section: 'manufacturers', action: 'edit') ? '(0, 1)' : '(1)'));

            $db->setQuery($query);
            $data = $db->loadObject();

            if (!$data) {
                throw new Exception(Text::_('JGLOBAL_RESOURCE_NOT_FOUND'), 404);
            }

            // Add links
            $data->details_link = Route::_('index.php?option=com_alfa&view=manufacturer&id=' . (int) $data->id, false);
            $data->link = Route::_('index.php?option=com_alfa&view=items&filter[manufacturer]=' . (int) $data->id, false);

            // Get manufacturer media
            $data->medias = MediaHelper::getMediaData(
                origin: 'manufacturer',
                itemIDs: (int) $data->id,
            );

            $this->_item[$pk] = $data;

            return $data;
        } catch (Exception $e) {
            if ($e->getCode() == 404) {
                throw $e;
            }

            $this->setError($e);
            $this->_item[$pk] = false;

            return false;
        }
    }
}
