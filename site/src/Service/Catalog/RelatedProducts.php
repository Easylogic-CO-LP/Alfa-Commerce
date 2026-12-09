<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Catalog\RelatedResolveEvent;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedItems;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedLink;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SelectionRules;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Joomla\CMS\Factory;

/**
 * The related products a visitor sees on a product's page: every product on the product's Related tab, in the order
 * staff set, that the listing shows the visitor. They are read through the site ItemsModel as the listing reads
 * products, with the listing's rules and no rule of their own (published, within their publish window, what the
 * visitor may see, the shop's hide out of stock), and with no search, so no search engine is asked and no result set
 * is announced: a product the listing would not show is left out and the next one takes its place. Each card is the
 * listing's card, opened on what its link names when the product offers it to the visitor
 * ({@see self::selectionOf()}): the link's combination, or the link's values (dimension values constrain the card
 * whether it draws them or not; option values are chosen), so its stock, its price and its buy form are that unit's,
 * priced by the pricing engine as any card is. A link naming what the product no longer offers the visitor opens its
 * card as the listing opens it. A unit with no price for the visitor shows with no price and no add to cart, as the
 * listing shows a product without one.
 *
 * The links are read once, every one in one statement, and handed to onAlfaRelatedResolve
 * ({@see RelatedResolveEvent}), whose listeners may add, remove and reorder them; their products are read in batches
 * of {@see self::BATCH}, each batch one read of the listing. What bounds that work is the list itself, which staff
 * write row by row on the product.
 *
 * @since  2.3.0
 */
final class RelatedProducts
{
    /**
     * How many linked products one read of the listing takes. A batch size: a list longer than this is read in
     * further batches, so reaching it leaves nothing out.
     *
     * @since  2.3.0
     */
    public const BATCH = 24;

    /**
     * The products to show, decorated by the site ItemsModel, in the order of their links.
     *
     * @param int $itemId The product whose page shows them.
     *
     * @return list<object>
     *
     * @since  2.3.0
     */
    public static function visible(int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        // Extensions may add, remove and reorder links before the read; a product is shown once.
        $plugins = AlfaPluginHelper::get();
        $plugins->importGroup('alfa');
        $event = RelatedResolveEvent::of(itemId: $itemId, links: RelatedItems::links(db: $db, itemId: $itemId));
        $plugins->dispatchIsolated($event);
        $links = self::onePerProduct(links: $event->links());
        $shown = [];

        foreach (array_chunk($links, self::BATCH) as $chunk) {
            $ids = array_map(static fn (RelatedLink $link): int => $link->itemId, $chunk);
            // What each preselecting link opens its card on, judged on the product as the visitor may buy it; a link
            // naming what the product no longer offers opens its card as the listing does.
            $data = ItemFieldsHelper::getDataForItems($ids);
            $selections = [];

            foreach ($chunk as $link) {
                $selection = $link->isPreselected() && isset($data[$link->itemId]) ? self::selectionOf(data: $data[$link->itemId], link: $link) : null;

                if ($selection !== null) {
                    $selections[$link->itemId] = $selection;
                }
            }

            $model = Models::create(ItemsModel::class, ['ignore_request' => true]);
            // No category of the page's: each card is drawn from its own levels, its default category's and the
            // Options, its link and its reload address under its default category, however the visitor reached the
            // product page (the model reads category_id from the request otherwise), as a module that shows the shop's cards reads.
            $model->setCategoryContext(categoryId: 0);
            // Under ignore_request populateState() never runs: the state is what is set here.
            $model->setState('filter.id', $ids);
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);
            $model->setState('list.ordering', 'a.id');
            $model->setState('list.direction', 'ASC');
            $model->setState('list.fullordering', 'a.id ASC');
            // The cards' reload URLs carry the context, so a card is drawn again from the levels it was drawn from.
            $model->setState('card.context', 'related');
            $model->setState('card.selections', $selections);
            $byId = [];

            foreach ((array) $model->getItems() as $row) {
                $byId[(int) $row->id] = $row;
            }

            foreach ($chunk as $link) {
                if (isset($byId[$link->itemId])) {
                    $shown[] = $byId[$link->itemId];
                }
            }
        }

        return $shown;
    }

    /**
     * What a preselecting link opens its product's card on, or null when the product as the visitor may buy it does
     * not offer it: the dimensions of the link's combination (a published combination of the product) and the link's
     * values split by {@see SelectionRules} into dimension values (ones a published combination carries, all of them
     * together on one) and option values (ones the product offers). On null the card opens as the listing opens it.
     *
     * @param object $data The product's field data ({@see ItemFieldsHelper::getDataForItems()}): fields, options and
     *                     its published combinations.
     * @param RelatedLink $link The link.
     *
     * @return array{selection: array<int, int>, optionValueIds: array<int, int>}|null
     *
     * @since  2.3.0
     */
    public static function selectionOf(object $data, RelatedLink $link): ?array
    {
        $rules = SelectionRules::forItem(item: $data);
        $selection = [];
        $options = [];

        if ($link->combinationId > 0) {
            $combination = null;

            foreach ((array) ($data->combinations ?? []) as $candidate) {
                if ((int) $candidate->id === $link->combinationId) {
                    $combination = $candidate;

                    break;
                }
            }

            if ($combination === null) {
                return null;
            }

            foreach ((array) ($combination->value_ids ?? []) as $valueId) {
                foreach ($rules->dimensions() as $fieldId => $values) {
                    if (isset($values[(int) $valueId])) {
                        $selection[$fieldId] = (int) $valueId;
                    }
                }
            }
        }

        foreach ($link->values as $fieldId => $valueId) {
            $verdict = $rules->verdict(fieldId: $fieldId, valueId: $valueId);

            if ($verdict === SelectionRules::OPTION) {
                $options[$fieldId] = $valueId;
            } elseif ($verdict === SelectionRules::DIMENSION && ($selection[$fieldId] ?? $valueId) === $valueId) {
                $selection[$fieldId] = $valueId;
            } else {
                return null;
            }
        }

        if ($selection !== [] && !self::carriedTogether(data: $data, selection: $selection)) {
            return null;
        }

        ksort($selection);
        ksort($options);

        return ['selection' => $selection, 'optionValueIds' => $options];
    }

    /**
     * Whether one of the product's combinations carries every dimension value of a selection, so the card opens on a
     * unit that has them all.
     *
     * @param object $data The product's field data, with its published combinations.
     * @param array<int, int> $selection The dimension values by field.
     *
     * @since  2.3.0
     */
    private static function carriedTogether(object $data, array $selection): bool
    {
        foreach ((array) ($data->combinations ?? []) as $combination) {
            if (array_diff(array_values($selection), array_map('intval', (array) ($combination->value_ids ?? []))) === []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The links with one link a product, the first kept: a product is shown once on a product's page.
     *
     * @param list<RelatedLink> $links The links, in their order.
     *
     * @return list<RelatedLink>
     *
     * @since  2.3.0
     */
    private static function onePerProduct(array $links): array
    {
        $kept = [];

        foreach ($links as $link) {
            if ($link instanceof RelatedLink && $link->itemId > 0 && !isset($kept[$link->itemId])) {
                $kept[$link->itemId] = $link;
            }
        }

        return array_values($kept);
    }
}
