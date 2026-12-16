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
use Alfa\Component\Alfa\Administrator\Model\ManufacturerModel as AdminManufacturerModel;
use Alfa\Component\Alfa\Api\Helper\ApiInclude;

/**
 * API Manufacturer model: the admin model plus resolved translations.
 *
 * Admin getItem() leaves translatable fields to the form layer (per-language
 * keys); an API item response needs them resolved in the request language,
 * which getApiItem() does for the answer alone.
 *
 * @since  2.0.0
 */
class ManufacturerModel extends AdminManufacturerModel implements AnswersItem
{
    /**
     * The record as the REST API answers it (the administrator's getItem() stays the one every method reads):
     * get the item with translatable fields resolved to the current language.
     *
     * @param int|null $pk The record id.
     *
     * @return mixed Object on success, false on failure.
     *
     * @since  2.0.0
     */
    public function getApiItem($pk = null)
    {
        $item = $this->getItem($pk);

        if ($item && !empty($item->id)) {
            foreach (['name', 'alias', 'desc', 'meta_title', 'meta_desc'] as $field) {
                $item->$field = MultilingualHelper::getTranslatedValue(
                    id:                (int) $item->id,
                    tableName:         '#__alfa_manufacturers',
                    primaryColumnName: 'id_manufacturer',
                    field:             $field,
                );
            }
        }

        // Every content language's texts, only when the read asks for them (include=translations).
        if ($item && !empty($item->id) && ApiInclude::asks(ApiInclude::TRANSLATIONS)) {
            // Full per-language map ({"en_gb": {...}, "el_gr": {...}}) so API
            // clients can read every translation and PATCH back the same
            // per-language keys the admin form posts (name_el_gr, ...).
            $item->translations = MultilingualHelper::getMultilingualData(
                currentId:         (int) $item->id,
                primaryColumnName: 'id_manufacturer',
                tableName:         '#__alfa_manufacturers',
            );
        }

        return $item;
    }
}
