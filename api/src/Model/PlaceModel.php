<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\PlaceModel as AdminPlaceModel;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Api\Helper\ApiInclude;

/**
 * API Place model: the admin model plus the name resolved in the request language, and every language's name when the
 * read asks for it (include=translations). A write takes the name per language in the translations object, as every
 * translated resource does.
 *
 * @since  2.3.0
 */
class PlaceModel extends AdminPlaceModel implements AnswersItem
{
    /**
     * The record as the REST API answers it (the administrator's getItem() stays the one every method reads):
     * get the place with its name resolved to the current language; what the countries and regions list gave it
     * (source_record) is the import's and is not answered.
     *
     * @param int|null $pk The record id.
     *
     * @return mixed Object on success, false on failure.
     *
     * @since  2.3.0
     */
    public function getApiItem($pk = null)
    {
        $item = $this->getItem($pk);

        if ($item && !empty($item->id)) {
            unset($item->source_record);
            $item->name = MultilingualHelper::getTranslatedValue(
                id:                (int) $item->id,
                tableName:         PlaceImport::TABLE,
                primaryColumnName: PlaceImport::LANG_PK,
                field:             'name',
            );

            if (ApiInclude::asks(ApiInclude::TRANSLATIONS)) {
                $item->translations = MultilingualHelper::getMultilingualData(
                    currentId:         (int) $item->id,
                    primaryColumnName: PlaceImport::LANG_PK,
                    tableName:         PlaceImport::TABLE,
                );
            }
        }

        return $item;
    }
}
