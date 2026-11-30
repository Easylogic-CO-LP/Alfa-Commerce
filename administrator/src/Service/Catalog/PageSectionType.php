<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;

/**
 * What a page section shows on the product page (#__alfa_page_sections.type): its own title and body, the payment
 * methods or the shipment methods block, or the values of an informational item field. A section of the methods
 * blocks takes that block out of the buy form while it applies to the product ({@see self::surface()}).
 *
 * @since  2.3.0
 */
enum PageSectionType: string
{
    /** Its title and its body, as the shop wrote them. */
    case Text = 'text';

    /** The payment methods block, each method as its plugin draws it. */
    case PaymentMethods = 'payment-methods';

    /** The shipment methods block, each method as its plugin draws it. */
    case ShipmentMethods = 'shipment-methods';

    /** The values the product carries for an informational item field. */
    case Field = 'field';

    /**
     * The type a stored value names, or null for a value that names none.
     *
     * @param string|null $value The stored value.
     *
     * @since  2.3.0
     */
    public static function tryOf(?string $value): ?self
    {
        return self::tryFrom(trim((string) $value));
    }

    /**
     * The language key of the type's name, for the forms and the list.
     *
     * @since  2.3.0
     */
    public function text(): string
    {
        return 'COM_ALFA_PAGESECTION_TYPE_' . strtoupper(str_replace('-', '_', $this->value));
    }

    /**
     * The product page slot whose block a section of this type holds: the payment or the shipment methods; null for a
     * section that holds no block.
     *
     * @since  2.3.0
     */
    public function surface(): ?ItemSurface
    {
        return match ($this) {
            self::PaymentMethods => ItemSurface::PaymentMethods,
            self::ShipmentMethods => ItemSurface::ShipmentMethods,
            default => null,
        };
    }
}
