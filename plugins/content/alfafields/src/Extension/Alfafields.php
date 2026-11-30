<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Plugin\Content\Alfafields\Extension;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Site\Service\Catalog\SpecificationValues;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\SubscriberInterface;
use Throwable;

/**
 * A product's specification values inside a text the shop writes: {alfafield colour} in a product's description or
 * page section shows that product's values of the field whose machine name is colour; {alfafield colour item=12}
 * shows product 12's, in any text that runs the content plugins (a Joomla article, a module that prepares its
 * content). The values read as the product's specifications show them, through this plugin's layout tmpl/default.php
 * (a template overrides it as html/plg_content_alfafields/default.php).
 *
 * A token whose field is not a specification of the product, whose product the visitor may not open, or that names no
 * product (no item= outside a product's page) is removed: nothing is printed for it. The values come from Alfa
 * Commerce ({@see SpecificationValues}): the page's own product from what its page already read, the other products of
 * one text in one read, never one read per token, each value named as the product's Specifications table names it.
 *
 * @since  2.3.0
 */
final class Alfafields extends CMSPlugin implements SubscriberInterface
{
    /**
     * The most products one text shows values of. A display limit: a text names a few products (a comparison, a buying
     * guide); a text that names more is a listing, the catalogue's work. The products are counted in the order the
     * text first names them; a token naming a product beyond them is removed, and the product page's own product is
     * not counted.
     *
     * @since  2.3.0
     */
    public const PRODUCTS_PER_TEXT = 50;

    /**
     * The context Alfa Commerce prepares a product page's texts in: the short description, the description and the
     * bodies of the page sections.
     *
     * @since  2.3.0
     */
    public const PRODUCT_CONTEXT = 'com_alfa.item';

    /**
     * A token: {alfafield followed by what it says, up to the closing brace.
     *
     * @since  2.3.0
     */
    private const TOKEN = '/\{alfafield\b([^{}]*)\}/i';

    /**
     * What a token says: the field's machine name, then item= and a product's number, or nothing.
     *
     * @since  2.3.0
     */
    private const TOKEN_TEXT = '/^([^\s=]+)(?:\s+item\s*=\s*(\d+))?$/i';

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
     * A text without a token costs one search for its opening word. When the values cannot be read, the tokens are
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

            if (!\is_string($text) || stripos($text, '{alfafield') === false) {
                continue;
            }

            try {
                $item->{$property} = $this->replace(text: $text, context: $context);
            } catch (Throwable $e) {
                AlfaLog::register();
                Log::add(
                    entry: sprintf('plg_content_alfafields: the field values of a text in %s could not be read, its tokens were removed: %s', $context, ErrorText::of(failure: $e)),
                    priority: Log::WARNING,
                    category: 'com_alfa.catalog',
                );

                $item->{$property} = (string) preg_replace(self::TOKEN, '', $text);
            }
        }
    }

    /**
     * The text with each token replaced by the values it names, or removed.
     *
     * @param string $text The text, HTML.
     * @param string $context Where the text comes from.
     *
     * @since  2.3.0
     */
    private function replace(string $text, string $context): string
    {
        if (preg_match_all(self::TOKEN, $text, $matches, PREG_SET_ORDER) === 0) {
            return $text;
        }

        $pageItemId = $context === self::PRODUCT_CONTEXT ? $this->pageItemId() : 0;
        $tokens = [];
        $named = [];
        $fieldNames = [];

        // What each token names, and the products of the text within the display limit, in the order first named.
        foreach ($matches as [$token, $said]) {
            $parsed = self::parse(said: $said, pageItemId: $pageItemId);

            if ($parsed !== null && $parsed['item'] !== $pageItemId && !isset($named[$parsed['item']])) {
                if (\count($named) < self::PRODUCTS_PER_TEXT) {
                    $named[$parsed['item']] = true;
                } else {
                    $parsed = null;
                }
            }

            $tokens[$token] = $parsed;

            if ($parsed !== null) {
                $fieldNames[$parsed['field']] = true;
            }
        }

        $itemIds = array_keys($named);

        if ($pageItemId > 0) {
            $itemIds[] = $pageItemId;
        }

        $values = $fieldNames === [] ? [] : SpecificationValues::of(
            itemIds: $itemIds,
            fieldNames: array_map('strval', array_keys($fieldNames)),
            pageItemId: $pageItemId,
        );

        return (string) preg_replace_callback(
            self::TOKEN,
            function (array $match) use ($tokens, $values): string {
                $parsed = $tokens[$match[0]] ?? null;
                $names = $parsed === null ? [] : ($values[$parsed['item']][$parsed['field']] ?? []);

                return $names === [] ? '' : $this->draw(field: $parsed['field'], itemId: $parsed['item'], values: $names);
            },
            $text,
        );
    }

    /**
     * What a token says: the field's machine name (lower case) and the product, or null when it names no product or
     * says something else. Markup an editor put inside the braces is ignored, and a non-breaking space counts as a
     * space.
     *
     * @param string $said What the token holds after {alfafield.
     * @param int $pageItemId The product of the page, 0 when the text is not a product page's.
     *
     * @return array{field: string, item: int}|null
     *
     * @since  2.3.0
     */
    private static function parse(string $said, int $pageItemId): ?array
    {
        $said = trim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($said), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if (preg_match(self::TOKEN_TEXT, $said, $parts) !== 1) {
            return null;
        }

        $itemId = isset($parts[2]) && $parts[2] !== '' ? (int) $parts[2] : $pageItemId;

        return $itemId > 0 ? ['field' => mb_strtolower($parts[1]), 'item' => $itemId] : null;
    }

    /**
     * The product whose page is being drawn: the product view's own id, 0 on any other page.
     *
     * @since  2.3.0
     */
    private function pageItemId(): int
    {
        $input = $this->getApplication()->getInput();

        if (RequestScalar::cmd(input: $input, name: 'option') !== 'com_alfa' || RequestScalar::cmd(input: $input, name: 'view') !== 'item') {
            return 0;
        }

        return max(0, RequestScalar::int(input: $input, name: 'id'));
    }

    /**
     * One token's values, drawn by the plugin's layout or a template's override of it.
     *
     * @param string $field The field's machine name, lower case.
     * @param int $itemId The product.
     * @param list<string> $values The names of the values, in the product's order.
     *
     * @since  2.3.0
     */
    private function draw(string $field, int $itemId, array $values): string
    {
        $displayData = ['field' => $field, 'itemId' => $itemId, 'values' => $values];

        ob_start();

        try {
            include PluginHelper::getLayoutPath(type: $this->_type, name: $this->_name, layout: 'default');
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
