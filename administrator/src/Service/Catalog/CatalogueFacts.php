<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\Database\DatabaseInterface;

/**
 * WHAT OF A RECORD THE PRODUCTS' CATALOGUE DATA HOLD, read before and after its save: the save rebuilds that data (the
 * price index, the search documents and words) only when it changed. A save of what the catalogue data never hold (a
 * description, a badge's place or colour) leaves the products as they are, and queues no background work.
 *
 * A category or a manufacturer: its state and, in every language, its name and alias. They are what its products'
 * search documents and words take from it (SearchDocumentBuilder::readFacets(): the published ones, by name and
 * alias). Its description, pictures, meta texts and the rest are read live by the pages that show them. A category's
 * own new-products days and its audience have their own rebuilds in CategoryModel (resyncNewDays(), the visibility
 * event).
 *
 *   Aeon, description changed in English          -> the same facts: nothing rebuilt
 *   Aeon renamed in Greek, or unpublished          -> other facts: its products rebuilt
 *
 * A discount rule: every column of its row the price index is made from, which is every column but those it never
 * reads (NOT_PRICED), and its eight scopes. Its names live in the language tables, which the index never reads (the
 * storefront reads them live, as it reads the badges and the filter switch).
 *
 *   aaa, badge moved to another corner             -> the same facts: nothing rebuilt
 *   aaa, value 10 -> 15, or a category added       -> other facts: the products it reaches, before and after, rebuilt
 *
 * @since  2.3.0
 */
final class CatalogueFacts
{
    /**
     * The columns of a category or manufacturer row its products' catalogue data hold.
     *
     * @var list<string>
     */
    public const LINKED_COLUMNS = ['state'];

    /**
     * The columns of its language rows they hold, in every language.
     *
     * @var list<string>
     */
    public const LINKED_LANGUAGE_COLUMNS = ['name', 'alias'];

    /**
     * The columns of a discount rule's row the price index never reads: the record's housekeeping, the legacy text, the
     * badge (its places, colours, class and corner, read live by the cards and the product page) and the filter switch
     * (read live by the shop's filters). Every other column counts, so a column added later counts until it is named
     * here.
     *
     * @var list<string>
     */
    public const NOT_PRICED = [
        'desc', 'checked_out', 'checked_out_time', 'created_by', 'modified', 'modified_by', 'filterable',
        'tag_list_slot', 'tag_item_slot', 'tag_bg', 'tag_color', 'tag_class', 'tag_corner',
    ];

    /**
     * The scopes of a discount rule, each its table and the columns of a row (never a row's own id, which a save
     * writes anew).
     *
     * @var array<string, list<string>>
     */
    public const DISCOUNT_SCOPES = [
        '#__alfa_discount_categories'          => ['category_id'],
        '#__alfa_discount_manufacturers'       => ['manufacturer_id'],
        '#__alfa_discount_places'              => ['place_id'],
        '#__alfa_discount_usergroups'          => ['usergroup_id'],
        '#__alfa_discount_users'               => ['user_id'],
        '#__alfa_discount_items'               => ['item_id', 'combination_id'],
        '#__alfa_discount_excluded_items'      => ['item_id', 'combination_id'],
        '#__alfa_discount_excluded_categories' => ['category_id'],
    ];

    /**
     * What the catalogue data hold of a category or a manufacturer: its state, and its name and alias in each language
     * that has a row for it.
     *
     * @param DatabaseInterface $db The database.
     * @param string $table The record's table, with the #__ prefix (#__alfa_categories, #__alfa_manufacturers).
     * @param string $languageKey The language tables' column naming the record (id_category, id_manufacturer).
     * @param int $id The record.
     *
     * @return array<string, mixed> The facts; equal arrays mean nothing the catalogue holds changed.
     *
     * @since  2.3.0
     */
    public static function linked(DatabaseInterface $db, string $table, string $languageKey, int $id): array
    {
        $facts = [
            'row' => $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(self::LINKED_COLUMNS))
                    ->from($db->quoteName($table))
                    ->where($db->quoteName('id') . ' = ' . $id),
            )->loadAssoc() ?: [],
        ];

        foreach (MultilingualHelper::getLanguageTags() as $tag) {
            if (!MultilingualHelper::hasLanguageTable(tableName: $table, langTag: $tag)) {
                continue;
            }

            $facts[$tag] = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(self::LINKED_LANGUAGE_COLUMNS))
                    ->from($db->quoteName($table . '_' . MultilingualHelper::normaliseTag(tag: $tag)))
                    ->where($db->quoteName($languageKey) . ' = ' . $id),
            )->loadAssoc() ?: [];
        }

        return $facts;
    }

    /**
     * What the price index is made from of a discount rule: its row but the columns it never reads, and each scope's
     * rows in a fixed order.
     *
     * @param DatabaseInterface $db The database.
     * @param int $id The rule.
     *
     * @return array<string, mixed> The facts; equal arrays mean no price the rule gives changed.
     *
     * @since  2.3.0
     */
    public static function discount(DatabaseInterface $db, int $id): array
    {
        $row = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_discounts'))
                ->where($db->quoteName('id') . ' = ' . $id),
        )->loadAssoc() ?: [];
        $facts = ['row' => array_diff_key($row, array_flip(self::NOT_PRICED))];

        foreach (self::DISCOUNT_SCOPES as $table => $columns) {
            $quoted = array_map([$db, 'quoteName'], $columns);
            $facts[$table] = $db->setQuery(
                $db->getQuery(true)
                    ->select($quoted)
                    ->from($db->quoteName($table))
                    ->where($db->quoteName('discount_id') . ' = ' . $id)
                    ->order($quoted),
            )->loadRowList() ?: [];
        }

        return $facts;
    }
}
