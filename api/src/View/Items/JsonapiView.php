<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Items;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Model\ItemsModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedItems;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedLink;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Alfa\Component\Alfa\Api\View\ApiItemView;
use Alfa\Component\Alfa\Api\View\ListsRequestTasks;
use Alfa\Component\Alfa\Api\View\ListsTranslations;
use Alfa\Component\Alfa\Api\View\PublishesStoredFigures;
use Alfa\Component\Alfa\Site\Service\Catalog\NewProducts;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Language\Text;

/**
 * The Items view
 *
 * @since  1.0.0
 */
class JsonApiView extends ApiItemView
{
    use ListsRequestTasks;
    use ListsTranslations {
        displayList as private listWithTranslations;
    }
    use PublishesStoredFigures;

    /**
     * The fields to render item in the documents
     *
     * @var array
     * @since  1.0.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'name',
        'alias',
        'short_desc',
        'full_desc',
        'meta_title',
        'meta_desc',
        'sku',
        'gtin',
        'mpn',
        'id_category_default',
        'state',
        'featured',
        'stock',
        'available_quantity',
        'quantity_min',
        'quantity_max',
        'quantity_step',
        'stock_action',
        'stock_low',
        'manage_stock',
        'backorder',
        'min_qty',
        'is_virtual',
        'width',
        'height',
        'depth',
        'weight',
        'meta_data',
        'robots',
        'discount_rules',
        'prices',
        'prices_state',
        'categories',
        'manufacturers',
        'labels',
        'label_corners',
        'label_list_slots',
        'label_item_slots',
        'hidden_labels',
        'new_label',
        'new_until',
        'new_label_corner',
        'own_labels',
        'shipments_scope',
        'shipments',
        'payments_scope',
        'payments',
        // Who may see and buy it (user ids, Joomla user group ids; none for everyone its categories allow), its own page
        // sections (each with its page_section_id and, for one of its own, its placement), its layouts and its low stock notice and stock messages, as its
        // form writes them.
        'allowedUsers',
        'allowedUserGroups',
        'sections',
        'layouts',
        'low_stock_notify',
        'stock_low_message',
        'stock_zero_message',
        // Its fields' order and the Required choices it pins, as its Variants tab writes them.
        'field_order',
        'field_required',
        'related',
        'medias',
        'translations',
        'fields',
        'options',
        'combinations',
        'informational',
        'publish_up',
        'publish_down',
        'created',
        'created_by',
        'modified',
        'commerce_changed_at',
        'modified_by',
        'ordering',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  1.0.0
     */
    protected $fieldsToRenderList = [
        'id',
        'name',
        'alias',
        'sku',
        'gtin',
        'mpn',
        'state',
        'featured',
        'stock',
        'available_quantity',
        'manage_stock',
        'stock_action',
        'is_virtual',
        'discount_rules',
        'combination_count',
        'id_category_default',
        'category_ids',
        'manufacturer_ids',
        'publish_up',
        'publish_down',
        'modified',
        // When the product's stock, prices or own fields last changed (UTC, to the microsecond): filter[changed_since].
        'commerce_changed_at',
        'ordering',
    ];

    /**
     * The list, and, when its filter[search] could not read every product (the shop's search index holds some not yet,
     * and more wait than one search reads directly) or read a word to its bound, a warning in meta.warnings beside the
     * answer's other warnings: {code: search_partial or search_cut, detail, parameter: filter[search]}.
     *
     * @param array|null $items The items, prepared; read from the model when null (with their translations when the
     *                          request asks for them).
     *
     * @return string The document.
     *
     * @since  3.0.0
     */
    public function displayList(?array $items = null)
    {
        $model = Models::of($this->getModel(), ItemsModel::class);

        // The search runs with the list's read: read first, so what it says is known before the document is written.
        if ($items === null) {
            $model->getItems();
        }

        $notice = method_exists($model, 'searchNotice') ? $model->searchNotice() : null;

        if ($notice !== null) {
            // addMeta() replaces a key: the warnings already given are kept before this one.
            $document = ApiDocument::of($this->getDocument());
            $document->addMeta('warnings', [...(array) ($document->toArray()['meta']['warnings'] ?? []), [
                'code' => $notice === 'COM_ALFA_ITEMS_LIST_SEARCH_PARTIAL' ? 'search_partial' : 'search_cut',
                'detail' => Text::sprintf($notice, WordIndex::LIVE_ITEMS, WordIndex::WORD_ROWS),
                'parameter' => 'filter[search]',
            ]]);
        }

        return $this->listWithTranslations($items);
    }

    /**
     * An item's price rows and option deltas as exact decimal text.
     *
     * A price row states an amount in its own currency (the shop's default when
     * it names none), published at that currency's scale; an adjust row of a
     * percentage operation states a percentage. An option's amount is a money
     * delta ('+', '-') in the shop's default currency, at its scale, or a
     * percentage ('%', '-%') in its own digits.
     *
     * @param object $item The item.
     *
     * @return object
     *
     * @since  2.0.0
     */
    protected function prepareItem($item)
    {
        if (isset($item->prices) && \is_array($item->prices)) {
            $item->prices = array_map(static function ($row) {
                $row = (array) $row;
                $percent = ($row['mode'] ?? 'price') === 'adjust' && \in_array($row['operation'] ?? null, ['%', '-%'], true);
                $scale = (int) ($row['currency_id'] ?? 0) > 0
                    ? Currency::loadById((int) $row['currency_id'])->getDecimalPlaces()
                    : self::defaultScale();

                foreach (['value', 'override_value'] as $field) {
                    if (\array_key_exists($field, $row)) {
                        $row[$field] = $percent ? self::storedRate(value: $row[$field]) : self::storedAmount(value: $row[$field], scale: $scale);
                    }
                }

                return $row;
            }, $item->prices);
        }

        if (isset($item->options) && \is_array($item->options)) {
            $item->options = array_map(static function ($option) {
                if (\is_array($option) && \array_key_exists('amount', $option)) {
                    $option['amount'] = \in_array($option['operation'] ?? null, ['+', '-'], true)
                        ? self::storedAmount(value: $option['amount'], scale: self::defaultScale())
                        : self::storedRate(value: $option['amount']);
                }

                return $option;
            }, $item->options);
        }

        // The labels the product ticks, as ids, the corners it chose for some of them (label_corners) and the places of
        // the card (label_list_slots) and of the product page (label_item_slots), each by label id, and the labels it
        // turns off where their categories would show them (hidden_labels): the shape a write sends; a label left out
        // of one keeps the label's own there.
        if (isset($item->labels) && \is_array($item->labels)) {
            $item->{ItemLabels::HIDDEN_FIELD} = ItemLabels::hiddenPosted(labels: $item->labels) ?? [];
            $ticks = ItemLabels::posted(labels: $item->labels);
            $chosen = static fn (string $key): object => (object) array_filter(
                array_combine(array_map('strval', array_keys($ticks)), array_column($ticks, $key)),
                static fn (?string $value): bool => $value !== null,
            );
            $item->labels = array_map('intval', array_keys($ticks));
            $item->label_corners = $chosen('corner');
            $item->label_list_slots = $chosen('list_slot');
            $item->label_item_slots = $chosen('item_slot');
        }

        // The product's choice for the New label (null as the shop, 1 always, 0 never), the New label's corner on it
        // (null as the label) and its own labels in their order, each with its text by language, colours, class, places
        // ('' not shown there), corner and period (UTC, null for no limit): the shape a write sends.
        if (\is_object($item) && property_exists($item, ItemLabels::NEW_COLUMN)) {
            $item->{ItemLabels::NEW_COLUMN} = ItemLabels::newChoice($item->{ItemLabels::NEW_COLUMN});
        }

        // The date it stays new until as the shop (UTC, as the product's publish dates read), null for the days of its
        // categories or of the shop.
        if (\is_object($item) && property_exists($item, NewProducts::UNTIL_COLUMN)) {
            $item->{NewProducts::UNTIL_COLUMN} = (string) $item->{NewProducts::UNTIL_COLUMN} !== '' && (int) $item->{NewProducts::UNTIL_COLUMN} > 0
                ? (string) $item->{NewProducts::UNTIL_COLUMN}
                : null;
        }

        if (\is_object($item) && property_exists($item, 'new_label_corner')) {
            $item->new_label_corner = (string) $item->new_label_corner !== '' ? (string) $item->new_label_corner : null;
        }

        if (isset($item->own_labels) && \is_array($item->own_labels)) {
            $item->own_labels = array_values(array_map(static fn (array $own): array => [
                'name' => (object) (array) ($own['name'] ?? []),
                'bg' => (string) ($own['bg'] ?? ''),
                'color' => (string) ($own['color'] ?? ''),
                'class' => (string) ($own['class'] ?? ''),
                'list_slot' => (string) ($own['list_slot'] ?? ''),
                'item_slot' => (string) ($own['item_slot'] ?? ''),
                'corner' => (string) ($own['corner'] ?? ''),
                'publish_up' => (string) ($own['publish_up'] ?? '') !== '' ? (string) $own['publish_up'] : null,
                'publish_down' => (string) ($own['publish_down'] ?? '') !== '' ? (string) $own['publish_down'] : null,
            ], array_filter($item->own_labels, static fn (mixed $own): bool => \is_array($own))));
        }

        // The shipping and payment methods the product is shipped and paid with, by id, [] for every method, beside
        // shipments_scope and payments_scope (all or only), the item form's choices: the shape a write sends. Each
        // combination carries its own (null: as the product's).
        foreach (['shipments', 'payments'] as $list) {
            if (isset($item->$list) && \is_array($item->$list)) {
                $item->$list = array_values(array_map('intval', $item->$list));
            }
        }

        // Who may see and buy it, by id; its layouts as an object of the form's names ('' for the menu's or the shop's).
        foreach (['allowedUsers', 'allowedUserGroups'] as $list) {
            if (isset($item->$list) && \is_array($item->$list)) {
                $item->$list = array_values(array_map('intval', $item->$list));
            }
        }

        if (isset($item->layouts) && \is_array($item->layouts)) {
            $item->layouts = (object) $item->layouts;
        }

        if (\is_object($item) && property_exists($item, 'low_stock_notify')) {
            $item->low_stock_notify = (int) $item->low_stock_notify;
        }

        // The related products, in their order, each {item_id, combination_id (null for none), values (an object of
        // field id to value id)}: the shape a write sends.
        if (isset($item->related) && \is_array($item->related)) {
            $item->related = array_values(array_map(static fn (RelatedLink $link): array => [
                'item_id' => $link->itemId,
                'combination_id' => $link->combinationId > 0 ? $link->combinationId : null,
                'values' => (object) array_combine(array_map('strval', array_keys($link->values)), array_values($link->values)),
            ], RelatedItems::posted(posted: $item->related)));
        }

        // A product that tracks stock and holds no stock record has none on the shelf: its stock and available_quantity
        // read 0. The inventory makes no record for a figure of 0, so a product created with stock 0 holds no figure,
        // which a client would take for "not tracked". A product that does not track stock and holds no figure reads
        // null for both; a stored figure is given as stored.
        if (\is_object($item) && (int) ($item->manage_stock ?? 0) === 1) {
            foreach (['stock', 'available_quantity'] as $figure) {
                if (property_exists($item, $figure) && $item->$figure === null) {
                    $item->$figure = 0.0;
                }
            }
        }

        return $item;
    }

    /**
     * The translations a list row carries with include=translations (ListsTranslations).
     *
     * @return array{0: string, 1: string, 2: string[]}
     *
     * @since  3.0.0
     */
    protected function translationSource(): array
    {
        return ['#__alfa_items', 'id_item', []];
    }
}
