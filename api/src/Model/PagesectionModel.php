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
use Alfa\Component\Alfa\Administrator\Model\PagesectionModel as AdminPagesectionModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Api\Helper\ApiInclude;

/**
 * API Page section model: the admin model plus the title and body resolved in the request language, and every
 * language's when the read asks for them (include=translations). A write posts them per language as the admin form
 * does (title_en_gb, body_en_gb); the key is made from the title when none is sent.
 *
 * @since  2.3.0
 */
class PagesectionModel extends AdminPagesectionModel
{
    /**
     * Get the section with its title and body resolved to the current language.
     *
     * @param int|null $pk The record id.
     *
     * @return mixed Object on success, false on failure.
     *
     * @since  2.3.0
     */
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item && !empty($item->id)) {
            foreach (PageSectionRecords::TEXTS as $field) {
                $item->$field = MultilingualHelper::getTranslatedValue(
                    id:                (int) $item->id,
                    tableName:         PageSectionRecords::TABLE,
                    primaryColumnName: PageSectionRecords::LANG_PK,
                    field:             $field,
                );
            }

            if (ApiInclude::asks(ApiInclude::TRANSLATIONS)) {
                $item->translations = MultilingualHelper::getMultilingualData(
                    currentId:         (int) $item->id,
                    primaryColumnName: PageSectionRecords::LANG_PK,
                    tableName:         PageSectionRecords::TABLE,
                );
            }
        }

        return $item;
    }
}
