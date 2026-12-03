<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Series;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * A document numbering series as its form shows it, and the series as their screen lists them.
 *
 * @since  2.3.0
 */
class JsonApiView extends BaseApiView
{
    /**
     * The fields to render item in the documents
     *
     * @var string[]
     * @since  2.3.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'doc_type',
        'code',
        'title',
        'prefix',
        'padding',
        'next_number',
        'year_scoped',
        'current_year',
        'branch_code',
        'is_default',
        'layout',
        'positions',
        'state',
        'seller_name',
        'seller_vat_number',
        'seller_tax_office',
        'seller_activity',
        'seller_address',
        'seller_extra',
        'last_issued_at',
        'created',
        'modified',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var string[]
     * @since  2.3.0
     */
    protected $fieldsToRenderList = [
        'id',
        'doc_type',
        'code',
        'title',
        'prefix',
        'padding',
        'next_number',
        'year_scoped',
        'branch_code',
        'is_default',
        'layout',
        'state',
        'documents_count',
        'references_count',
        'last_issued_at',
    ];

    /**
     * The texts of the document's places as an object by language, as a write sends them; the figures as numbers.
     *
     * @param object $item The series.
     *
     * @return object
     *
     * @since  2.3.0
     */
    protected function prepareItem($item)
    {
        if (!\is_object($item)) {
            return $item;
        }

        if (property_exists($item, 'positions')) {
            $positions = json_decode((string) ($item->positions ?? ''), true);
            $item->positions = \is_array($positions) && $positions !== [] ? $positions : (object) [];
        }

        foreach (['padding', 'next_number', 'year_scoped', 'current_year', 'is_default', 'state', 'documents_count', 'references_count'] as $key) {
            if (isset($item->$key)) {
                $item->$key = (int) $item->$key;
            }
        }

        return parent::prepareItem($item);
    }
}
