<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Documenttypes;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Api\View\ApiItemView;
use Alfa\Component\Alfa\Api\View\ListsTranslations;

/**
 * The Documenttypes view
 *
 * @since  2.0.0
 */
class JsonApiView extends ApiItemView
{

    use ListsTranslations;

    /**
     * The fields to render item in the documents
     *
     * `corrects` is the list of sales type aliases a credit type corrects, read
     * only: the controller drops it from every write.
     *
     * @var array
     * @since  2.0.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'alias',
        'name',
        'family',
        'quantity_pool',
        'shows_prices',
        'movement_mode',
        'requires_original',
        'corrects',
        'requires_buyer_tax_id',
        'stock_effect',
        'default_layout',
        'icon',
        'color',
        'ordering',
        'state',
        'is_core',
        'provider',
        'provider_version',
        'translations',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  2.0.0
     */
    protected $fieldsToRenderList = [
        'id',
        'alias',
        'name',
        'family',
        'quantity_pool',
        'shows_prices',
        'movement_mode',
        'requires_original',
        'requires_buyer_tax_id',
        'stock_effect',
        'icon',
        'color',
        'ordering',
        'state',
        'is_core',
    ];

    /**
     * A type as a read gives it, with requires_original: whether its documents name the document they correct, which
     * its family decides ({@see DocumentHelper::requiresOriginal()}), required for a credit type and no for any other.
     *
     * @param object $item The type's row.
     *
     * @return object
     *
     * @since  2.3.0
     */
    protected function prepareItem($item)
    {
        $item->requires_original = (string) ($item->family ?? '') === DocumentHelper::FAMILY_CREDIT ? 'required' : 'no';

        return parent::prepareItem($item);
    }

    /**
     * The translations a list row carries with include=translations (ListsTranslations).
     *
     * @return array{0: string, 1: string, 2: string[]}
     *
     * @since  2.3.0
     */
    protected function translationSource(): array
    {
        return ['#__alfa_document_types', 'id_document_type', []];
    }
}
