<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Plugin\Content\Alfaitems\Extension;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\SubscriberInterface;
use Throwable;

/**
 * A shop's products inside a text: {alfaitem 12} draws product 12's card, {alfaitem sku=AB-12} the card of the product
 * whose SKU is AB-12, and {alfacategory 5} the first products of category 5 as a grid of cards, in the category's own
 * order, with a link to the category, in any text that runs the content plugins (a Joomla article, a product's or a
 * category's text, a module that prepares its content). Each card is the one the shop's lists draw, with its price and
 * its add to cart ({@see ProductCards}), through this plugin's layouts tmpl/item.php and tmpl/category.php (a template
 * overrides them as html/plg_content_alfaitems/item.php and category.php).
 *
 * A token whose product or category the visitor cannot see (unpublished, outside its publish window, restricted to
 * others, out of stock while the shop hides such products, under an unpublished category), that names nothing or says
 * something else, is removed: nothing is printed for it. The products and categories of one text are read together,
 * one read per kind ({@see ProductCards::of()}), never one per token; the cards' styles and scripts are added only to a
 * page that draws one. Only a page of the site draws cards: any other reader of a text (the search index, a feed, the
 * administrator) gets it with the tokens taken out.
 *
 * @since  2.3.0
 */
final class Alfaitems extends CMSPlugin implements SubscriberInterface
{
    /**
     * The most products one text names one by one ({alfaitem}): a display limit. A text names a few products (a
     * buying guide, a comparison); one that names more is a listing, the catalogue's and the category grid's work. The
     * products are counted in the order the text first names them; a token naming a product beyond them is removed.
     *
     * @since  2.3.0
     */
    public const PRODUCTS_PER_TEXT = 24;

    /**
     * The most categories one text draws ({alfacategory}): a display limit, counted in the order the text first names
     * them; a token naming a category beyond them is removed.
     *
     * @since  2.3.0
     */
    public const CATEGORIES_PER_TEXT = 4;

    /**
     * How many of a category's first products its grid shows when the plugin's option says nothing: a display limit.
     *
     * @since  2.3.0
     */
    public const CATEGORY_COUNT = 8;

    /**
     * The most products a category's grid shows, whatever the option says: a display limit, the largest the option
     * offers.
     *
     * @since  2.3.0
     */
    public const CATEGORY_COUNT_MAX = 24;

    /**
     * A token: {alfaitem or {alfacategory followed by what it says, up to the closing brace.
     *
     * @since  2.3.0
     */
    private const TOKEN = '/\{(alfaitem|alfacategory)\b([^{}]*)\}/i';

    /**
     * A paragraph that holds one token and nothing else but spaces: an editor wraps a token on a line of its own in
     * one, and a card or a grid is a block a paragraph cannot hold, so the token takes the paragraph's place.
     *
     * @since  2.3.0
     */
    private const ALONE = '/<p\b[^>]*>(?:\s|&nbsp;|\xC2\xA0)*(\{(?:alfaitem|alfacategory)\b[^{}]*\})(?:\s|&nbsp;|\xC2\xA0)*<\/p>/i';

    /**
     * The events this plugin answers.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
     */
    public static function getSubscribedEvents(): array
    {
        return ['onContentPrepare' => 'onContentPrepare'];
    }

    /**
     * Replace the tokens of a text being prepared: its text, and its intro and full text when it carries them apart.
     * A text without a token costs one search for each opening word. When the cards cannot be read, the tokens are
     * removed and the reason is logged, so a token is never printed as it was typed.
     *
     * @param ContentPrepareEvent $event The text being prepared, with its context.
     *
     * @since  2.3.0
     */
    public function onContentPrepare(ContentPrepareEvent $event): void
    {
        $item = $event->getItem();
        $context = $event->getContext();

        foreach (['text', 'introtext', 'fulltext'] as $property) {
            $text = $item->{$property} ?? null;

            if (!\is_string($text) || (stripos($text, '{alfaitem') === false && stripos($text, '{alfacategory') === false)) {
                continue;
            }

            try {
                $item->{$property} = $this->replace(text: $text, context: $context);
            } catch (Throwable $e) {
                AlfaLog::register();
                Log::add(
                    entry: sprintf('plg_content_alfaitems: the products of a text in %s could not be read, its tokens were removed: %s', $context, ErrorText::of(failure: $e)),
                    priority: Log::WARNING,
                    category: 'com_alfa.catalog',
                );

                $item->{$property} = self::withoutTokens(text: $text);
            }
        }
    }

    /**
     * The text with each token replaced by the cards it names, or removed.
     *
     * @param string $text The text, HTML.
     * @param string $context Where the text comes from.
     *
     * @since  2.3.0
     */
    private function replace(string $text, string $context): string
    {
        $app = $this->getApplication();

        if ($context === 'com_finder.indexer' || !$app->isClient('site') || !$app->getDocument() instanceof HtmlDocument) {
            return self::withoutTokens(text: $text);
        }

        $text = (string) preg_replace(self::ALONE, '$1', $text);

        if (preg_match_all(self::TOKEN, $text, $matches, PREG_SET_ORDER) === 0) {
            return $text;
        }

        $tokens = [];
        $products = [];
        $categories = [];

        // What each token names, within the display limits, in the order first named.
        foreach ($matches as [$token, $kind, $said]) {
            $parsed = self::parse(kind: $kind, said: $said);

            if ($parsed !== null) {
                $named = $parsed['kind'] === 'sku' ? 'sku:' . $parsed['sku'] : $parsed['kind'] . ':' . $parsed['id'];

                if ($parsed['kind'] === 'category') {
                    if (!isset($categories[$named]) && \count($categories) >= self::CATEGORIES_PER_TEXT) {
                        $parsed = null;
                    } else {
                        $categories[$named] = $parsed;
                    }
                } elseif (!isset($products[$named]) && \count($products) >= self::PRODUCTS_PER_TEXT) {
                    $parsed = null;
                } else {
                    $products[$named] = $parsed;
                }
            }

            $tokens[$token] = $parsed;
        }

        if ($products === [] && $categories === []) {
            return self::withoutTokens(text: $text);
        }

        $cards = ProductCards::of(
            itemIds: array_column(array_filter($products, static fn (array $named): bool => $named['kind'] === 'item'), 'id'),
            skus: array_column(array_filter($products, static fn (array $named): bool => $named['kind'] === 'sku'), 'sku'),
            categoryIds: array_column($categories, 'id'),
            perCategory: $this->categoryCount(),
        );

        $this->loadLanguage();

        return (string) preg_replace_callback(
            self::TOKEN,
            function (array $match) use ($tokens, $cards): string {
                $parsed = $tokens[$match[0]] ?? null;

                if ($parsed === null) {
                    return '';
                }

                if ($parsed['kind'] === 'category') {
                    $category = $cards['categories'][$parsed['id']] ?? null;

                    return $category === null ? '' : $this->draw(layout: 'category', displayData: ['categoryId' => $parsed['id']] + $category);
                }

                $itemId = $parsed['kind'] === 'sku' ? (int) ($cards['skus'][$parsed['sku']] ?? 0) : $parsed['id'];
                $card = $cards['items'][$itemId] ?? '';

                return $card === '' ? '' : $this->draw(layout: 'item', displayData: ['itemId' => $itemId, 'card' => $card]);
            },
            $text,
        );
    }

    /**
     * What a token says: a product by its number or by its SKU, or a category by its number; null when it says
     * anything else. Markup an editor put inside the braces is ignored, a non-breaking space counts as a space, and a
     * SKU may stand in quotes.
     *
     * @param string $kind alfaitem or alfacategory, as typed.
     * @param string $said What the token holds after its name.
     *
     * @return array{kind: string, id: int, sku: string}|null kind is item, sku or category; sku is lower case.
     *
     * @since  2.3.0
     */
    private static function parse(string $kind, string $said): ?array
    {
        $kind = strtolower($kind);
        $said = trim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($said), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if (preg_match('/^\d+$/', $said) === 1) {
            $id = (int) $said;

            return $id > 0 ? ['kind' => $kind === 'alfacategory' ? 'category' : 'item', 'id' => $id, 'sku' => ''] : null;
        }

        if ($kind !== 'alfaitem' || preg_match('/^sku\s*=\s*(.+)$/is', $said, $parts) !== 1) {
            return null;
        }

        $sku = trim($parts[1]);

        if (preg_match('/^(["\'])(.*)\1$/s', $sku, $quoted) === 1) {
            $sku = trim($quoted[2]);
        }

        return $sku !== '' ? ['kind' => 'sku', 'id' => 0, 'sku' => mb_strtolower($sku)] : null;
    }

    /**
     * The text with every token taken out, the paragraph that held one alone with it.
     *
     * @param string $text The text, HTML.
     *
     * @since  2.3.0
     */
    private static function withoutTokens(string $text): string
    {
        return (string) preg_replace(self::TOKEN, '', (string) preg_replace(self::ALONE, '', $text));
    }

    /**
     * How many of a category's first products its grid shows: the plugin's option, within the display limit.
     *
     * @since  2.3.0
     */
    private function categoryCount(): int
    {
        return max(1, min(self::CATEGORY_COUNT_MAX, (int) $this->params->get('category_count', self::CATEGORY_COUNT)));
    }

    /**
     * One token's cards, drawn by the plugin's layout or a template's override of it.
     *
     * @param string $layout item or category.
     * @param array<string, mixed> $displayData What the layout draws.
     *
     * @since  2.3.0
     */
    private function draw(string $layout, array $displayData): string
    {
        ob_start();

        try {
            include PluginHelper::getLayoutPath(type: $this->_type, name: $this->_name, layout: $layout);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
