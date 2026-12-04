<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemListSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;

/**
 * One label a product shows: a short text in a badge, with its colours, an extra class for the template, where it
 * shows on a catalogue card and on the product page (no slot: Not shown automatically there, drawn nowhere by itself
 * and kept in the product's labels for a template override, {@see Labels::carried()}), and its corner of the image. Four kinds
 * wear the same badge (the item.label layout): a discount's sale tag, the automatic New label, one of the shop's
 * predefined labels (the Labels screen, Product data > Labels) and a product's own label. {@see Labels} decides which
 * labels a product shows.
 *
 * @since  2.3.0
 */
final readonly class Label
{
    /**
     * A discount's sale tag: its customer name, where the discount places it.
     *
     * @since  2.3.0
     */
    public const KIND_SALE = 'sale';

    /**
     * The automatic label of a new product (NewProducts), set once in Options > General > Products.
     *
     * @since  2.3.0
     */
    public const KIND_NEW = 'new';

    /**
     * One of the shop's predefined labels (the Labels screen), ticked on the product.
     *
     * @since  2.3.0
     */
    public const KIND_PREDEFINED = 'predefined';

    /**
     * A product's own label, kept with the product, shown between its dates.
     *
     * @since  2.3.0
     */
    public const KIND_CUSTOM = 'custom';

    /**
     * @param string $key What names the label: new, a predefined label's id, custom-<n> for the product's n-th own
     *                    label, or sale-<discount id>.
     * @param string $kind One of the KIND_ constants.
     * @param string $name The text shown, in the request's language.
     * @param string $bg The background colour (CSS); '' = the storefront's token.
     * @param string $color The text colour (CSS); '' = the storefront's token.
     * @param string $class Extra CSS class(es) on the badge; '' = none.
     * @param string $listSlot The card's slot (an ItemListSurface value); '' = not shown automatically on cards.
     * @param string $itemSlot The page's slot (an ItemSurface value); '' = not shown automatically on the product page.
     * @param LabelCorner $corner Its corner of the image, when its slot is the image.
     *
     * @since  2.3.0
     */
    public function __construct(
        public string $key,
        public string $kind,
        public string $name,
        public string $bg,
        public string $color,
        public string $class,
        public string $listSlot,
        public string $itemSlot,
        public LabelCorner $corner,
    ) {
    }

    /**
     * A label from its stored settings: a row of the Labels screen, the Options' New label, or a product's own label.
     * The name is a text by language ({@see MultilingualHelper::resolveLangMap()}) or a plain text; a slot left out is
     * the image, an empty one is not shown.
     *
     * @param string $key The label's key.
     * @param string $kind One of the KIND_ constants.
     * @param array<string, mixed> $settings name, bg, color, class, list_slot, item_slot, corner.
     *
     * @since  2.3.0
     */
    public static function fromSettings(string $key, string $kind, array $settings): self
    {
        $name = $settings['name'] ?? '';
        $name = \is_object($name) ? (array) $name : $name;

        return new self(
            key: $key,
            kind: $kind,
            // A product's own label is the product's text: without one in the page's language it shows the default
            // language's only as the shop's Options say. A shop's label and the New label are names, which always do.
            name: trim($kind === self::KIND_CUSTOM ? MultilingualHelper::resolveTextMap(map: $name) : MultilingualHelper::resolveLangMap(map: $name)),
            bg: trim((string) ($settings['bg'] ?? '')),
            color: trim((string) ($settings['color'] ?? '')),
            class: trim((string) ($settings['class'] ?? '')),
            listSlot: trim((string) ($settings['list_slot'] ?? ItemListSurface::Image->value)),
            itemSlot: trim((string) ($settings['item_slot'] ?? ItemSurface::Image->value)),
            corner: LabelCorner::of(isset($settings['corner']) ? (string) $settings['corner'] : null),
        );
    }

    /**
     * Whether the label is drawn by itself in a context: it has a text and a slot there. One that is not is Not shown
     * automatically there: still among the product's labels ($this->item->labels), for a template override to print.
     *
     * @param bool $isListing True for a catalogue card, false for the product page.
     *
     * @since  2.3.0
     */
    public function shownOn(bool $isListing): bool
    {
        return $this->name !== '' && ($isListing ? $this->listSlot : $this->itemSlot) !== '';
    }

    /**
     * The slot the label lands in where it shows, validated against the context's own surface enum; a stored value
     * that is not a slot of this context lands in the image.
     *
     * @param bool $isListing True for a catalogue card, false for the product page.
     *
     * @since  2.3.0
     */
    public function slotFor(bool $isListing): ItemListSurface|ItemSurface
    {
        return $isListing
            ? (ItemListSurface::tryFrom($this->listSlot) ?? ItemListSurface::Image)
            : (ItemSurface::tryFrom($this->itemSlot) ?? ItemSurface::Image);
    }

    /**
     * The same label in another corner: a product's own choice over the label's.
     *
     * @param LabelCorner $corner The corner.
     *
     * @since  2.3.0
     */
    public function inCorner(LabelCorner $corner): self
    {
        return $this->placed(corner: $corner, listSlot: $this->listSlot, itemSlot: $this->itemSlot);
    }

    /**
     * The same label at another place of the product page: a product's own choice over the label's. The card keeps the
     * label's place.
     *
     * @param string $itemSlot The product page's slot (an ItemSurface value).
     *
     * @since  2.3.0
     */
    public function atItemSlot(string $itemSlot): self
    {
        return $this->placed(corner: $this->corner, listSlot: $this->listSlot, itemSlot: $itemSlot);
    }

    /**
     * The same label at another place of the catalogue card: a product's own choice over the label's. The product page
     * keeps the label's place.
     *
     * @param string $listSlot The card's slot (an ItemListSurface value).
     *
     * @since  2.3.0
     */
    public function atListSlot(string $listSlot): self
    {
        return $this->placed(corner: $this->corner, listSlot: $listSlot, itemSlot: $this->itemSlot);
    }

    /**
     * Whether the label sits in the image somewhere it shows: on a card or on the product page.
     *
     * @since  2.3.0
     */
    public function inImage(): bool
    {
        return ($this->listSlot !== '' && $this->slotFor(true) === ItemListSurface::Image)
            || ($this->itemSlot !== '' && $this->slotFor(false) === ItemSurface::Image);
    }

    /**
     * The label as the REST API states it: its key, its text and its corner.
     *
     * @return array{key: string, name: string, corner: string}
     *
     * @since  2.3.0
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'name' => $this->name, 'corner' => $this->corner->value];
    }

    /**
     * The same label in a corner and at places of the card and of the product page.
     *
     * @param LabelCorner $corner The corner.
     * @param string $listSlot The card's slot.
     * @param string $itemSlot The product page's slot.
     *
     * @since  2.3.0
     */
    private function placed(LabelCorner $corner, string $listSlot, string $itemSlot): self
    {
        return new self(
            key: $this->key,
            kind: $this->kind,
            name: $this->name,
            bg: $this->bg,
            color: $this->color,
            class: $this->class,
            listSlot: $listSlot,
            itemSlot: $itemSlot,
            corner: $corner,
        );
    }
}
