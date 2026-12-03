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
 * language's when the read asks for them (include=translations). A write takes them in the translations object, as
 * that read gives them; the key is made from the title when none is sent. The placement, the publishing dates and the
 * access level are written through the admin form's fields as the Page sections screen writes them: a date as
 * Y-m-d H:i:s in the account's time zone (its own, else the site's), stored in UTC; a PATCH that leaves one out keeps
 * it.
 *
 * @since  2.3.0
 */
class PagesectionModel extends AdminPagesectionModel implements AnswersItem
{
    /**
     * The record as the REST API answers it (the administrator's getItem() stays the one every method reads):
     * get the section with its title and body resolved to the current language.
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
