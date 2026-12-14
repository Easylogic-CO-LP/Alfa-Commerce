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
use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\AppliedDiscount;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * The labels a product shows, and how they reach a catalogue card and the product page.
 *
 * Three kinds come from here, in this order: the automatic New label (its look set once in Options > General >
 * Products, next to the days), shown on a product as the product chose (its new_label column): while NewProducts says
 * it is new (until its own date, else for the shop's days), always, or never, in its own
 * corner or one of the product's; the shop's labels (the Labels screen,
 * `#__alfa_labels`) the product ticks, each in the corner and at the places of the card and of the product page the
 * product chose for it or the label's own, and those whose categories reach the product, which the product did not turn
 * off, at the label's own places (ItemLabels::shows()); and the product's own labels, each between its dates. The fourth kind, a discount's sale tag,
 * comes from the product's applied discounts, and {@see self::contribute()} puts all four on the product's surface
 * slots: one item.labels descriptor per slot, per corner in the image slot, so the labels of one corner stack one under
 * the other and a template keeps rendering its slots as before. A label set to Not shown automatically in a context is
 * drawn on no slot there and stays in the product's labels ({@see self::carried()}), for a template override to print.
 *
 * What the catalogue list pays: one query for the page's products' rows ({@see self::warm()}, ItemLabels::rowsOf()),
 * and once a request one for the shop's published labels and two for their categories ({@see self::predefined()}) and,
 * when a label's categories need it, one for the categories' tree (CategoryScope); never one per product. A product's
 * categories are those the list's row and the product page already hold (category_ids, categories): the categories the
 * visitor sees it in, as the page sections read them. The New check and the product's own labels read the created,
 * publish_up, new_label, new_until and label_settings columns the list already selects.
 *
 * @since  2.3.0
 */
final class Labels
{
    /**
     * The New label's look, in the component params.
     *
     * @since  2.3.0
     */
    public const PARAM_NEW_LABEL = 'new_label';

    /**
     * The key of the automatic New label.
     *
     * @since  2.3.0
     */
    public const KEY_NEW = 'new';

    /**
     * The key of a product's own labels: custom-1, custom-2 and so on, in the product's order.
     *
     * @since  2.3.0
     */
    public const KEY_CUSTOM = 'custom';

    /**
     * The shop's published labels, by id, in their order; null until read.
     *
     * @var array<int, Label>|null
     * @since  2.3.0
     */
    private static ?array $predefined = null;

    /**
     * The shop's published labels the filters offer, by id, in their order; null until read.
     *
     * @var array<int, Label>|null
     * @since  2.3.0
     */
    private static ?array $filterable = null;

    /**
     * The New label's look; read once, whatever the days.
     *
     * @var Label|null
     * @since  2.3.0
     */
    private static ?Label $new = null;

    /**
     * The products' ticks read so far, by product id then by label id, each with the product's corner and places of the
     * card and of the product page for it (NULL = the label's own); [] for a product with none.
     *
     * @var array<int, array<int, array{corner: string|null, list_slot: string|null, item_slot: string|null}>>
     * @since  2.3.0
     */
    private static array $rows = [];

    /**
     * The labels the products read so far turn off where their categories would show them, by product id; [] for a
     * product with none.
     *
     * @var array<int, list<int>>
     * @since  2.3.0
     */
    private static array $hidden = [];

    /**
     * The categories of the shop's published labels that name some, by id; null until read.
     *
     * @var array<int, array{categories: list<int>, with_subcategories: bool, excluded: list<int>}>|null
     * @since  2.3.0
     */
    private static ?array $scopes = null;

    /**
     * The shop's labels a product may show now: published and within their publishing period, by id, in the order of
     * the Labels screen. Their names are in the request's language.
     *
     * @return array<int, Label>
     *
     * @since  2.3.0
     */
    public static function predefined(): array
    {
        if (self::$predefined !== null) {
            return self::$predefined;
        }

        $labels = [];
        $rows = self::records(publishedOnly: true);

        foreach ($rows as $row) {
            $labels[(int) $row->id] = self::fromRecord($row);
        }

        self::$scopes = ItemLabels::scopesOf(db: Factory::getContainer()->get(DatabaseInterface::class), labels: $rows);

        return self::$predefined = $labels;
    }

    /**
     * The categories of the shop's published labels that name some, by id, read with them once a request
     * ({@see self::predefined()}): what the storefront's labels filter and its counts reach products by.
     *
     * @return array<int, array{categories: list<int>, with_subcategories: bool, excluded: list<int>}>
     *
     * @since  2.3.0
     */
    public static function scopes(): array
    {
        self::predefined();

        return self::$scopes ?? [];
    }

    /**
     * The shop's labels the storefront filters offer: the published ones within their period that are set as
     * filterable, by id, in the order of the Labels screen (a filters module, a menu item's preset filters, the REST
     * API's filter[label]).
     *
     * @return array<int, Label>
     *
     * @since  2.3.0
     */
    public static function filterable(): array
    {
        if (self::$filterable !== null) {
            return self::$filterable;
        }

        $labels = [];

        foreach (self::records(publishedOnly: true) as $row) {
            if ((int) $row->filterable === 1) {
                $labels[(int) $row->id] = self::fromRecord($row);
            }
        }

        return self::$filterable = $labels;
    }

    /**
     * Every label of the Labels screen, whatever its state, by id, in their order, with its state and its publishing
     * dates (UTC, null for none): what the administrator's pickers of labels list by the one rule of the record pickers
     * (RecordPickerPolicy), a product's Labels tab and the Products list's batch.
     *
     * @return array<int, object{id: int, state: int, publish_up: string|null, publish_down: string|null, label: Label}>
     *
     * @since  2.3.0
     */
    public static function all(): array
    {
        $labels = [];

        foreach (self::records(publishedOnly: false) as $row) {
            $labels[(int) $row->id] = (object) [
                'id' => (int) $row->id,
                'state' => (int) $row->state,
                'publish_up' => $row->publish_up,
                'publish_down' => $row->publish_down,
                'with_subcategories' => (int) ($row->with_subcategories ?? 1),
                'label' => self::fromRecord($row),
            ];
        }

        return $labels;
    }

    /**
     * The automatic New label as the shop set it, whatever the days: a product that always shows it shows it while the
     * shop counts no product as new too. Until the Options are saved once, it is the look their form gives as its
     * default.
     *
     * @since  2.3.0
     */
    public static function newLabel(): Label
    {
        if (self::$new === null) {
            $stored = ComponentHelper::getParams('com_alfa')->get(self::PARAM_NEW_LABEL, ComponentOptions::defaults()[self::PARAM_NEW_LABEL]);
            self::$new = Label::fromSettings(key: self::KEY_NEW, kind: Label::KIND_NEW, settings: self::settingsOf($stored));
        }

        return self::$new;
    }

    /**
     * Read the rows of these products in one query, the labels each is given one by one and those it turns off, for
     * the products not read yet; the list calls it once for its page, so {@see self::of()} then costs no query per
     * card.
     *
     * @param int[] $itemIds The products.
     *
     * @since  2.3.0
     */
    public static function warm(array $itemIds): void
    {
        $missing = [];

        foreach ($itemIds as $itemId) {
            $itemId = (int) $itemId;

            if ($itemId > 0 && !isset(self::$rows[$itemId])) {
                $missing[$itemId] = $itemId;
            }
        }

        if ($missing === []) {
            return;
        }

        $read = ItemLabels::rowsOf(db: Factory::getContainer()->get(DatabaseInterface::class), itemIds: array_values($missing));

        foreach ($missing as $itemId) {
            self::$rows[$itemId] = $read['ticks'][$itemId] ?? [];
            self::$hidden[$itemId] = $read['hidden'][$itemId] ?? [];
        }
    }

    /**
     * The labels a product shows in a context, in order: {@see self::carried()} without the labels that are not shown
     * automatically there (no slot in the context). These are the ones drawn on the product's slots
     * ({@see self::contribute()}).
     *
     * @param object $item The product (id, created, publish_up, new_label, new_until, label_settings).
     * @param bool $isListing True for a catalogue card, false for the product page.
     * @param string|null $now The moment (UTC); the pricing engine's clock when omitted.
     *
     * @return list<Label>
     *
     * @since  2.3.0
     */
    public static function of(object $item, bool $isListing, ?string $now = null): array
    {
        return array_values(array_filter(self::carried(item: $item, now: $now), static fn (Label $label): bool => $label->shownOn($isListing)));
    }

    /**
     * The labels a product carries, in order: the New label, the shop's labels it ticks or its categories reach and it
     * does not turn off ({@see ItemLabels::shows()}), its own labels; the same on its page and on its cards. A label that is not shown automatically in a context (Not shown automatically, no
     * slot there) is among them: it is drawn nowhere by itself there, and a template override prints it where it wants
     * from the product's labels, which the storefront models fill from here: $this->item->labels on the product page
     * (tmpl/item/default.php) and on a card of the shop's listings (tmpl/items/default_item.php), and $item->labels on
     * a card drawn from the items model's products by any other extension. Each label has its name, colours (bg,
     * color) and class, and {@see Label::shownOn()} says whether it is drawn by itself, on the product page (false) or
     * on a card (true):
     *
     *   foreach ($this->item->labels as $label) { if (!$label->shownOn(false)) { echo $label->name; } }
     *
     * A label without a text is left out, and one of the product's own labels outside its dates. The sale tags are
     * not among them: a discount's tag is the discount's ({@see self::contribute()}).
     *
     * @param object $item The product (id, created, publish_up, new_label, new_until, label_settings, and its categories:
     *                     category_ids as the list's row holds them, or categories by id as the product page does).
     * @param string|null $now The moment (UTC); the pricing engine's clock when omitted.
     *
     * @return list<Label>
     *
     * @since  2.3.0
     */
    public static function carried(object $item, ?string $now = null): array
    {
        $itemId = (int) ($item->id ?? 0);

        if ($itemId <= 0) {
            return [];
        }

        self::warm([$itemId]);
        $ticks = self::$rows[$itemId];
        $settings = ItemLabels::settingsOf($item->label_settings ?? null);
        $now ??= ActiveDateCondition::now();
        $labels = [];

        // The New label while the product counts as new: as it chose, always or never, or as the shop, until its own
        // date, else for the shop's days (none at no days).
        if (NewProducts::isItemNew(item: $item, now: $now)) {
            $labels[] = self::placed(self::newLabel(), ['corner' => $settings['new']['corner']]);
        }

        $scopes = self::scopes();
        $categories = $scopes === [] ? [] : self::categoriesOf(item: $item);

        foreach (self::predefined() as $labelId => $label) {
            if (\array_key_exists($labelId, $ticks)) {
                $labels[] = self::placed($label, $ticks[$labelId]);
            } elseif (ItemLabels::shows(labelId: $labelId, ticks: $ticks, hidden: self::$hidden[$itemId] ?? [], scope: $scopes[$labelId] ?? null, categoryIds: $categories)) {
                $labels[] = $label;
            }
        }

        foreach ($settings['own'] as $index => $own) {
            if (self::within(settings: $own, now: $now)) {
                $labels[] = Label::fromSettings(key: self::KEY_CUSTOM . '-' . ($index + 1), kind: Label::KIND_CUSTOM, settings: $own);
            }
        }

        return array_values(array_filter($labels, static fn (Label $label): bool => $label->name !== ''));
    }

    /**
     * Put the product's labels and its sale tags on its surface slots, for the templates' Surface::render(): one
     * item.labels descriptor per slot, and per corner in the image slot, in which the labels stand in order: the sale
     * tags of the applied discounts with a slot in the context, then {@see self::of()}. The item's surfaces are read-only
     * once handed out: the labels join a new map of them, made only when a label is added.
     *
     * @param object $item The rendered item (carries ->price and ->surfaces).
     * @param bool $isListing True for a catalogue card (ItemListSurface slots), false for the product page (ItemSurface).
     *
     * @since  2.3.0
     */
    public static function contribute(object $item, bool $isListing): void
    {
        $groups = [];
        $price = $item->price ?? null;

        if (\is_object($price) && method_exists($price, 'getDiscounts')) {
            foreach ($price->getDiscounts()->getApplied() as $discount) {
                $label = self::saleTag($discount);

                if ($label->shownOn($isListing)) {
                    self::group($groups, $label, $isListing);
                }
            }
        }

        foreach (self::of($item, $isListing) as $label) {
            self::group($groups, $label, $isListing);
        }

        if ($groups === []) {
            return;
        }

        $slots = $item->surfaces instanceof SurfaceMap ? $item->surfaces->toArray() : (array) ($item->surfaces ?? []);

        foreach ($groups as $slot => $corners) {
            foreach ($corners as $corner => $labels) {
                $slots[$slot][] = [
                    'layout' => 'item.labels',
                    'layoutData' => [
                        'labels' => $labels,
                        'corner' => (string) $corner,
                        'context' => $isListing ? 'list' : 'item',
                        'slot' => (string) $slot,
                    ],
                    'layoutPluginType' => '',
                    'layoutPluginName' => '',
                    'showon' => '',
                ];
            }
        }

        $item->surfaces = new SurfaceMap($slots);
    }

    /**
     * A discount's sale tag as a label: its customer name, slots (none: no badge there), colours, class and corner.
     *
     * @param AppliedDiscount $discount The applied discount.
     *
     * @since  2.3.0
     */
    public static function saleTag(AppliedDiscount $discount): Label
    {
        return new Label(
            key: 'sale-' . $discount->id,
            kind: Label::KIND_SALE,
            name: trim((string) $discount->name),
            bg: trim($discount->tagBg),
            color: trim($discount->tagColor),
            class: trim($discount->tagClass),
            listSlot: trim($discount->tagListSlot),
            itemSlot: trim($discount->tagItemSlot),
            corner: LabelCorner::of($discount->tagCorner),
        );
    }

    /**
     * The labels as the REST API states them: the ones the storefront shows in the context, key, name and corner each
     * (a shop label's key is its id). A label not shown automatically there is not stated.
     *
     * @param list<Label> $labels The labels the product carries ({@see self::carried()}).
     * @param bool $isListing True for a catalogue card, false for the product page.
     *
     * @return list<array{key: string, name: string, corner: string}>
     *
     * @since  2.3.0
     */
    public static function forWire(array $labels, bool $isListing): array
    {
        return array_values(array_map(
            static fn (Label $label): array => $label->toArray(),
            array_filter($labels, static fn (mixed $label): bool => $label instanceof Label && $label->shownOn($isListing)),
        ));
    }

    /**
     * Forget what was read: the shop's labels and the products' ticks. For a process that changes the labels, the
     * Options or the ticks and reads again.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$predefined = null;
        self::$filterable = null;
        self::$new = null;
        self::$rows = [];
        self::$hidden = [];
        self::$scopes = null;
    }

    /**
     * The rows of the Labels screen, in their order, each with its name in the request's language: the published ones
     * within their period, or every one.
     *
     * @param bool $publishedOnly Only the labels a product may show now.
     *
     * @return list<object>
     *
     * @since  2.3.0
     */
    private static function records(bool $publishedOnly): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.state', 'a.publish_up', 'a.publish_down', 'a.bg', 'a.color', 'a.class', 'a.list_slot', 'a.item_slot', 'a.corner', 'a.filterable', 'a.with_subcategories']))
            ->from($db->quoteName('#__alfa_labels', 'a'))
            ->order($db->quoteName('a.ordering') . ' ASC')
            ->order($db->quoteName('a.id') . ' ASC');

        if ($publishedOnly) {
            $now = $db->quote(ActiveDateCondition::now());
            $query->where($db->quoteName('a.state') . ' = 1')
                ->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= ' . $now . ')')
                ->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' >= ' . $now . ')');
        }

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_labels',
            langPrimaryColumn: 'id_label',
            fields:            ['name'],
        );

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * A product's categories as the storefront holds them: the list's row's category_ids (the ids, comma separated),
     * else the product page's categories, by id.
     *
     * @param object $item The product.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function categoriesOf(object $item): array
    {
        $ids = isset($item->category_ids) ? (\is_array($item->category_ids) ? $item->category_ids : explode(',', (string) $item->category_ids))
            : array_keys(\is_array($item->categories ?? null) ? $item->categories : []);

        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    /**
     * A shop label from its row: its key is its id.
     *
     * @param object $row The row, its name resolved.
     *
     * @since  2.3.0
     */
    private static function fromRecord(object $row): Label
    {
        return Label::fromSettings(key: (string) (int) $row->id, kind: Label::KIND_PREDEFINED, settings: [
            'name' => (string) ($row->name ?? ''),
            'bg' => $row->bg,
            'color' => $row->color,
            'class' => $row->class,
            'list_slot' => $row->list_slot,
            'item_slot' => $row->item_slot,
            'corner' => $row->corner,
        ]);
    }

    /**
     * Add a label to its slot's group; the image slot groups by corner, the other slots in one row.
     *
     * @param array<string, array<string, list<Label>>> $groups The groups, by slot then by corner.
     * @param Label $label The label.
     * @param bool $isListing The context.
     *
     * @since  2.3.0
     */
    private static function group(array &$groups, Label $label, bool $isListing): void
    {
        $slot = $label->slotFor($isListing)->value;
        $corner = $slot === ItemListSurface::Image->value ? $label->corner->value : '';
        $groups[$slot][$corner][] = $label;
    }

    /**
     * The label in the corner and at the places of the card and of the product page the product chose for it, each else
     * the label's.
     *
     * @param Label $label The label.
     * @param array{corner?: string|null, list_slot?: string|null, item_slot?: string|null} $choice The product's choice;
     *                                                                                             NULL or '' for the
     *                                                                                             label's own.
     *
     * @since  2.3.0
     */
    private static function placed(Label $label, array $choice): Label
    {
        $corner = LabelCorner::tryFrom(trim((string) ($choice['corner'] ?? '')));
        $listSlot = LabelSlots::kept(slot: $choice['list_slot'] ?? '', isListing: true);
        $itemSlot = LabelSlots::kept(slot: $choice['item_slot'] ?? '', isListing: false);

        if ($corner !== null) {
            $label = $label->inCorner($corner);
        }

        if ($listSlot !== '') {
            $label = $label->atListSlot($listSlot);
        }

        return $itemSlot !== '' ? $label->atItemSlot($itemSlot) : $label;
    }

    /**
     * Whether a product's own label is within its period at a moment: from its start (or always) and not past its end.
     *
     * @param array<string, mixed> $settings The label's settings (publish_up, publish_down as UTC texts, '' = none).
     * @param string $now The moment (UTC).
     *
     * @since  2.3.0
     */
    private static function within(array $settings, string $now): bool
    {
        $from = trim((string) ($settings['publish_up'] ?? ''));
        $to = trim((string) ($settings['publish_down'] ?? ''));

        return ($from === '' || $from <= $now) && ($to === '' || $to >= $now);
    }

    /**
     * One label's settings as an array, its name map an array too: the Registry hands a subform's value as an object.
     *
     * @param mixed $stored The settings, an array or an object.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function settingsOf(mixed $stored): array
    {
        $settings = (array) $stored;

        if (isset($settings['name']) && \is_object($settings['name'])) {
            $settings['name'] = (array) $settings['name'];
        }

        return $settings;
    }
}
