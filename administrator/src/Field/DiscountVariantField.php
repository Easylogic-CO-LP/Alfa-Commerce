<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedItems;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/**
 * A discount rule's product row, its variant cell (DiscountItemsField): the whole product, or one of its current
 * variants by its label (an unpublished one marked so). It reads its row's product (the row's item_id); a row with no
 * product yet, or a product with no variant, draws a line that says so and names the whole product. A variant the row
 * names that is no longer the product's is kept as the selected choice and marked, so that the save refuses it rather
 * than turning it into the whole product. When the row's product changes, the cell is drawn again by the server
 * (DiscountController::variantCell(), at the cell's data-url) and swapped in by discount-variants.js.
 *
 * Drawn by form.field.discountvariant, which a template overrides at
 * html/layouts/com_alfa/form/field/discountvariant.php.
 * It posts the combination id, or '' for the whole product.
 *
 * @since  2.3.0
 */
class DiscountVariantField extends FormField
{
    /**
     * The form field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'DiscountVariant';

    /**
     * The layout.
     *
     * @var string
     * @since  2.3.0
     */
    protected $layout = 'form.field.discountvariant';

    /**
     * The renderer of com_alfa's layout, whichever component the page that draws the form is: the template's
     * html/layouts/com_alfa first, then the component's layouts.
     *
     * @param string $layoutId The layout.
     *
     * @since  2.3.0
     */
    protected function getRenderer($layoutId = 'default')
    {
        $renderer = parent::getRenderer($layoutId);
        $renderer->setComponent('com_alfa');
        $renderer->setClient('admin');

        return $renderer;
    }

    /**
     * The layout's data: the row's product, its current variants ({@see RelatedItems::choices()}), the cell's value and
     * the address that draws the cell again for another product.
     *
     * @since  2.3.0
     */
    protected function getLayoutData()
    {
        $itemId = (int) ($this->form?->getValue('item_id') ?? 0);
        $combinationId = is_numeric($this->value) ? max(0, (int) $this->value) : 0;
        $combinations = RelatedItems::choices(db: Factory::getContainer()->get('DatabaseDriver'), itemId: $itemId)['combinations'];

        return array_merge(parent::getLayoutData(), [
            'itemId' => $itemId,
            'combinations' => $combinations,
            'combinationId' => $combinationId,
            'known' => $combinationId === 0 || \in_array($combinationId, array_map(static fn (array $combination): int => (int) $combination['id'], $combinations), true),
            'url' => Route::_('index.php?option=com_alfa&task=discount.variantCell&format=json&' . Session::getFormToken() . '=1', false),
        ]);
    }
}
