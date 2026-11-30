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
 * Where the product page shows a section (#__alfa_page_sections.placement): the sections under the product, the
 * default, where the menu item's presentation applies (one under the other, tabs or an accordion); or one of the
 * places an informational field can be shown at ({@see \Alfa\Component\Alfa\Administrator\Event\ItemFields\FieldPlacement}),
 * where the section is a small block of its title and its content, contributed to that place's slot of
 * {@see ItemSurface}. Each value is its slot's, so a template reads the slot it prints. The cases are listed in the
 * order the section form offers them.
 *
 * @since  2.3.0
 */
enum PageSectionPlacement: string
{
    /** With the sections under the product. The default. */
    case Sections = 'sections';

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

    /** In the buy box, with the specifications: the Specifications slot inside the buy form. */
    case Specifications = 'specifications';

    /**
     * The placement of a section as the storefront reads it: the one it stores, the default when it stores none or a
     * value no writer stores (PagesectionTable refuses one).
     *
     * @param string|null $value The stored value.
     *
     * @since  2.3.0
     */
    public static function of(?string $value): self
    {
        return self::tryOf($value) ?? self::Sections;
    }

    /**
     * The placement a value names: the default for an empty value, null for a value that names none.
     *
     * @param string|null $value The stored or posted value.
     *
     * @since  2.3.0
     */
    public static function tryOf(?string $value): ?self
    {
        $value = trim((string) $value);

        return $value === '' ? self::Sections : self::tryFrom($value);
    }

    /**
     * The product page slot a section of this placement is contributed to; null for the sections under the product,
     * which draw it among themselves.
     *
     * @since  2.3.0
     */
    public function surface(): ?ItemSurface
    {
        return $this === self::Sections ? null : ItemSurface::from($this->value);
    }

    /**
     * The language key of the placement's name, for the section form and the list.
     *
     * @since  2.3.0
     */
    public function text(): string
    {
        return 'COM_ALFA_PAGESECTION_PLACEMENT_' . strtoupper(str_replace('-', '_', $this->value));
    }
}
