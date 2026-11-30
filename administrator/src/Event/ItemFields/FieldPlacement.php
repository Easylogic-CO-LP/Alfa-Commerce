<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Event\ItemFields;

defined('_JEXEC') or die;

/**
 * Where the product page shows an informational item field, as the back office stores it on the field definition
 * (#__alfa_item_fields.placement): each case is a product page slot of {@see ItemSurface} where a field's values read
 * well, and its value is that slot's ({@see self::surface()}), so a field plugin asks {@see ItemViewEvent::placement()}
 * for the builder of the slot the shop chose and never maps the stored value itself. The cases are listed in the order
 * the item field form offers them.
 *
 * Only an informational field has a placement, and the item field form offers the setting for such a field only. A
 * field the customer chooses (a variation or an option) has none, whatever its definition stores: it is drawn in the
 * buy form while the shop sells online, and in catalogue-only mode, where there is no buy form, its values are listed
 * read only in the Specifications section (ReadOnlyFields). {@see self::of()} is where that is decided.
 *
 * @since  2.3.0
 */
enum FieldPlacement: string
{
    /** Under the product title. */
    case Title = 'title';

    /** Under the price. */
    case Price = 'price';

    /** Under the short description. */
    case ShortDescription = 'short-description';

    /** In the description section, after the product's text. */
    case FullDescription = 'full-description';

    /** Beside the add to cart button. */
    case NearAddToCart = 'near-add-to-cart';

    /** In the buy box, as a specification: the Specifications slot inside the buy form. The default. */
    case Specifications = 'specifications';

    /** A row of the Specifications section's table, under the two columns. */
    case SpecificationsSection = 'specifications-section';

    /** Not shown automatically: a template override prints the field where it wants. */
    case Manual = 'manual';

    /**
     * The placement of an informational field: the one its definition stores, the default when it stores none or an
     * unknown value. Null for a field the customer chooses, which has no placement: what its definition stores is not
     * read.
     *
     * @param object $field The field definition (->informational, ->placement).
     *
     * @since  2.3.0
     */
    public static function of(object $field): ?self
    {
        if (empty($field->informational)) {
            return null;
        }

        return self::tryFrom((string) ($field->placement ?? '')) ?? self::Specifications;
    }

    /**
     * The product page slot this placement names.
     *
     * @since  2.3.0
     */
    public function surface(): ItemSurface
    {
        return ItemSurface::from($this->value);
    }

    /**
     * The language key of the placement's name, for the item field form.
     *
     * @since  2.3.0
     */
    public function text(): string
    {
        return 'COM_ALFA_ITEMFIELD_PLACEMENT_' . strtoupper(str_replace('-', '_', $this->value));
    }
}
