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
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryAncestry;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ItemModel as BaseItemModel;
use Joomla\CMS\Router\Route;
use Joomla\Database\ParameterType;

/**
 * Category model
 *
 * @since  1.0.0
 */
class CategoryModel extends BaseItemModel
{
    public $_item;
    protected $_context = 'com_alfa.category';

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
        $this->setState('category.id', $id);

        parent::populateState();
    }

    /**
     * Get category item: the category of its page, the page of its products. The page opens when the category and every
     * category above it are published and allowed to the visitor (CatalogAccessPolicy), the one rule its cards are
     * shown by ({@see CategoryAncestry::pageOpens()}), as Joomla's own category page opens. Whoever may edit categories
     * also opens one that is unpublished, or under one that is, as a product's page shows them a product that is not
     * published. Any other, or one that does not exist, is refused with a 404.
     *
     * @param int|null $pk Category ID
     *
     * @return object|false Category object, or false on an error other than not found
     *
     * @throws Exception 404 when the category's page does not open to the visitor, or the category does not exist.
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        $pk = (!empty($pk)) ? $pk : (int) $this->getState('category.id');

        // Return cached
        if (isset($this->_item[$pk])) {
            return $this->_item[$pk];
        }

        if (!CategoryAncestry::pageOpens(categoryId: (int) $pk, unpublished: AdminAlfaHelper::can(section: 'categories', action: 'edit'))) {
            throw new Exception(Text::_('JGLOBAL_CATEGORY_NOT_FOUND'), 404);
        }

        try {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select('a.*')
                ->from($db->quoteName('#__alfa_categories', 'a'));

            // Resolve translatable fields in the active language (current ->
            // default -> '') from the per-language tables. No main-table fallback.
            MultilingualHelper::addMultilingualJoinToQuery(
                query:             $query,
                mainAlias:         'a',
                mainPrimaryColumn: 'id',
                langTableBase:     '#__alfa_categories',
                langPrimaryColumn: 'id_category',
                fields:            ['name', 'alias', 'desc', 'meta_title', 'meta_desc'],
            );

            $query->where($db->quoteName('a.id') . ' = :pk')
                ->bind(':pk', $pk, ParameterType::INTEGER);

            $db->setQuery($query);
            $data = $db->loadObject();

            if (!$data) {
                throw new Exception(Text::_('JGLOBAL_CATEGORY_NOT_FOUND'), 404);
            }

            // Layout overrides and listing defaults decoded here once; consumers
            // receive ready arrays.
            $data->layouts = json_decode($data->layouts ?: '{}', true) ?: [];
            $data->list_options = json_decode($data->list_options ?: '{}', true) ?: [];

            // Add links
            $data->link = Route::_('index.php?option=com_alfa&view=items&category_id=' . (int) $data->id, false);

            // Get category media
            $data->medias = MediaHelper::getMediaData(
                origin: 'category',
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
