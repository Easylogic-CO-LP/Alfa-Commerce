<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Content;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextToken;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Service\Catalog\FieldValues;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductDetails;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Throwable;

/**
 * The codes of a product's own texts and of the sections of its page, drawn: what the Alfa Commerce system plugin
 * calls for every text that runs Joomla's content plugins. They show the product of the page, in the context of a
 * product's page (com_alfa.item). The syntax is {@see TextTokens}'s:
 *
 *   {afield 3}                a field's name and the page's product's values of it: "Material: Wool, Cashmere";
 *                             show=value the values only, show=label the name only
 *   {aproduct weight}         a detail of the product that is not a field ({@see TextTokens::DETAILS}), with show= as
 *                             a field's
 *   {apayment}, {ashipping}   the payment or shipping methods that apply to the product, as its buy box shows them
 *                             (each set to show on the product page); show=label their names, show=image their
 *                             pictures; {apayment 2} method 2 only, while it applies to the product, whatever its
 *                             switch for the product page, show=label its name, show=content its description,
 *                             show=image its picture; show=label image=yes puts each picture before its name
 *   {asection 164}            a section, whatever its placement, as a block of its title and its text, when it
 *                             applies to the product ({@see PageSections::forCode()}); {asection delivery} by its key,
 *                             {asection own-5} the product's own section 5. A section printed by its code prints no
 *                             other section's code: {asection 7} in the text of section 164 is taken out of it before
 *                             it is drawn, so a code never leads back to itself
 *
 * In a text of any other context (an article, a category's description) there is no product: {afield} and {aproduct}
 * print nothing, and {apayment} and {ashipping} draw the methods that apply to every product and to the visitor, those
 * no category, manufacturer or product list of theirs keeps out, whatever their setting for the product page
 * ({@see ProductMethods::of()} without a product). An article with {ashipping show=label} lists the names of the shipping
 * methods every product can use; the same article with {afield 3} shows nothing there. A field or a detail of another
 * product ({afield 3 item=12}) and any other code in braces are left as typed, in every context: an extension that draws
 * them draws them, and without one they print as typed, as Joomla prints a code no plugin reads.
 *
 * A code with nothing to show prints nothing, its name included, and a line it leaves empty is taken out
 * ({@see TextTokens::replace()}). Each code is drawn by its layout of the component, layouts/tokens/<name>.php
 * ({@see self::draw()}), which a template overrides as html/layouts/com_alfa/tokens/<name>.php. The data of a text is
 * read once per kind, never once per code, from what the product's page already read.
 *
 * @since  2.3.0
 */
final class TextVariables
{
    /**
     * The context Alfa Commerce prepares a product page's texts in.
     *
     * @since  2.3.0
     */
    public const PRODUCT_CONTEXT = 'com_alfa.item';

    /**
     * Draw the codes of a text being prepared by the content plugins: its text, and its intro and full text when it
     * carries them apart. When the data cannot be read, the codes are taken out and the reason is logged, so a code of
     * the product is never printed as it was typed.
     *
     * @param object $item The text's owner, as the content plugins receive it (text, introtext, fulltext).
     * @param string $context Where the text comes from.
     *
     * @since  2.3.0
     */
    public static function prepareItem(object $item, string $context): void
    {
        foreach (['text', 'introtext', 'fulltext'] as $property) {
            $text = $item->{$property} ?? null;

            if (!\is_string($text) || !TextTokens::has($text, TextTokens::NAMES)) {
                continue;
            }

            try {
                $item->{$property} = self::prepare(text: $text, context: $context);
            } catch (Throwable $e) {
                AlfaLog::register();
                Log::add(
                    entry: sprintf('Alfa Commerce: the codes of a text in %s could not be drawn and were taken out: %s', $context, ErrorText::of(failure: $e)),
                    priority: Log::WARNING,
                    category: 'com_alfa.catalog',
                );

                $item->{$property} = self::strip(text: $text);
            }
        }
    }

    /**
     * The text with each of its codes replaced by what it shows, or taken out: the page's product's in the context of a
     * product's page; in any other no product's, and the methods that apply to every product. A text without a code is
     * returned as it is, at the cost of one search.
     *
     * @param string $text The text, HTML.
     * @param string $context Where the text comes from, as the content plugins are told.
     *
     * @since  2.3.0
     */
    public static function prepare(string $text, string $context): string
    {
        if (!TextTokens::has($text, TextTokens::NAMES)) {
            return $text;
        }

        $page = $context === self::PRODUCT_CONTEXT ? PageProduct::get() : null;
        $read = self::read(text: $text, page: $page);

        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_SITE);

        return TextTokens::replace(
            text: $text,
            names: TextTokens::NAMES,
            draw: static fn (TextToken $token): string => TextTokens::namesAnother(token: $token) ? $token->typed : self::token(token: $token, read: $read, page: $page),
            // A block of methods, or a section, takes the place of the paragraph it stands alone in.
            isBlock: static fn (TextToken $token): bool => $token->name === TextTokens::SECTION
                || (\in_array($token->name, [TextTokens::PAYMENT, TextTokens::SHIPPING], true) && $token->show() === ''),
        );
    }

    /**
     * The text with the codes of the product taken out, and the lines they leave empty: what a reader that draws none
     * gets. A field or a detail of another product stays as typed.
     *
     * @param string $text The text.
     *
     * @since  2.3.0
     */
    public static function strip(string $text): string
    {
        return TextTokens::replace(
            text: $text,
            names: TextTokens::NAMES,
            draw: static fn (TextToken $token): string => TextTokens::namesAnother(token: $token) ? $token->typed : '',
        );
    }

    /**
     * One code drawn by its layout of the component (layouts/tokens/<name>.php), or a template's override of it
     * (html/layouts/com_alfa/tokens/<name>.php): the one place a code's markup comes from.
     *
     * @param string $name The layout's name: afield, aproduct, apayment or ashipping.
     * @param array<string, mixed> $displayData What the layout draws.
     *
     * @since  2.3.0
     */
    public static function draw(string $name, array $displayData): string
    {
        return Layout::render('tokens.' . $name, $displayData);
    }

    /**
     * Everything the codes of a text name, read once per kind: the page's product's values of the fields named, its
     * details when one is named, and the methods that apply to it.
     *
     * @param string $text The text.
     * @param object|null $page The page's product.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function read(string $text, ?object $page): array
    {
        $pageItemId = $page !== null ? (int) ($page->id ?? 0) : 0;
        $fieldIds = [];
        $details = false;
        $methods = [];

        foreach (TextTokens::of(text: $text, names: TextTokens::NAMES) as $token) {
            if (TextTokens::namesAnother(token: $token)) {
                continue;
            }

            match ($token->name) {
                TextTokens::PAYMENT, TextTokens::SHIPPING => $methods[$token->name] = true,
                TextTokens::FIELD => $fieldIds[$token->id] = true,
                // A section is read from the page's product, which holds its sections already.
                TextTokens::SECTION => null,
                default => $details = true,
            };
        }

        return [
            'page' => $pageItemId,
            'values' => $fieldIds === [] || $pageItemId === 0 ? [] : FieldValues::of(itemIds: [$pageItemId], fieldIds: array_keys($fieldIds), pageItemId: $pageItemId),
            'labels' => $fieldIds === [] ? [] : FieldValues::labels(fieldIds: array_keys($fieldIds)),
            'details' => !$details || $pageItemId === 0 ? [] : ProductDetails::of(itemIds: [$pageItemId], pageItem: $page),
            'payment' => isset($methods[TextTokens::PAYMENT]) ? ProductMethods::of(kind: ProductMethods::PAYMENT, item: $page) : [],
            'shipment' => isset($methods[TextTokens::SHIPPING]) ? ProductMethods::of(kind: ProductMethods::SHIPMENT, item: $page) : [],
        ];
    }

    /**
     * One code's markup, '' when it has nothing to show.
     *
     * @param TextToken $token The code.
     * @param array<string, mixed> $read What the text's codes name ({@see self::read()}).
     * @param object|null $page The page's product.
     *
     * @since  2.3.0
     */
    private static function token(TextToken $token, array $read, ?object $page): string
    {
        return match ($token->name) {
            TextTokens::PAYMENT, TextTokens::SHIPPING => self::methods(token: $token, methods: $token->name === TextTokens::PAYMENT ? $read['payment'] : $read['shipment'], page: $page),
            TextTokens::SECTION => self::section(token: $token, page: $page),
            default => self::productData(token: $token, read: $read),
        };
    }

    /**
     * A section's code drawn by the layout tokens/asection: the section it names, whatever its placement, as a block of
     * its title and its text ({@see PageSections::forCode()}, which takes the section codes out of that text first); ''
     * on a page of no product, and for a section that does not apply, is hidden by the product or shows nothing.
     *
     * @param TextToken $token The code, {asection 164}.
     * @param object|null $page The page's product.
     *
     * @since  2.3.0
     */
    private static function section(TextToken $token, ?object $page): string
    {
        $section = $page === null ? null : PageSections::forCode(item: $page, token: $token);

        return $section === null ? '' : self::draw(name: TextTokens::SECTION, displayData: ['section' => $section]);
    }

    /**
     * A field's or a detail's markup, '' when the product has no value of it.
     *
     * @param TextToken $token The code, afield or aproduct, of the page's product.
     * @param array<string, mixed> $read What the text's codes name ({@see self::read()}).
     *
     * @since  2.3.0
     */
    private static function productData(TextToken $token, array $read): string
    {
        $itemId = (int) $read['page'];

        if ($itemId <= 0) {
            return '';
        }

        if ($token->name === TextTokens::FIELD) {
            $values = $read['values'][$itemId][$token->id] ?? [];

            return $values === [] ? '' : self::draw(name: TextTokens::FIELD, displayData: [
                'fieldId' => $token->id,
                'itemId' => $itemId,
                'label' => $read['labels'][$token->id] ?? '',
                'values' => $values,
                'show' => $token->show(),
            ]);
        }

        $details = $read['details'][$itemId] ?? null;
        $value = $details === null ? '' : self::detail(detail: $token->detail, details: $details);

        return $value === '' ? '' : self::draw(name: TextTokens::PRODUCT, displayData: [
            'detail' => $token->detail,
            'itemId' => $itemId,
            'label' => Text::_('COM_ALFA_VARIABLE_DETAIL_' . strtoupper($token->detail)),
            'value' => $value,
            'show' => $token->show(),
        ]);
    }

    /**
     * A methods code's markup: the block of every method (on a product's page, the buy box's own block), one
     * method's row, or their names or descriptions; '' when no method of them applies.
     *
     * @param TextToken $token The code.
     * @param list<object> $methods The methods that apply.
     * @param object|null $page The page's product.
     *
     * @since  2.3.0
     */
    private static function methods(TextToken $token, array $methods, ?object $page): string
    {
        // The method the code names by its number, whatever its own switch for the product page; without a number, the
        // block's on a product's page (those set to show there), every one that applies in a text of no product.
        $methods = ProductMethods::forCode(methods: $methods, id: $token->id, onProductPage: $page !== null);

        if ($methods === []) {
            return '';
        }

        $kind = $token->name === TextTokens::PAYMENT ? ProductMethods::PAYMENT : ProductMethods::SHIPMENT;

        // The whole block on a product's page is the buy box's own, the parts the methods' plugins add included, and it
        // is drawn once on a page: where it was drawn already, this code prints nothing (PageSections::drawsBlock()).
        // It is signed, so the page knows a text it printed holds it and the buy box takes nothing
        // (PageSections::settle()).
        if ($page !== null && $token->id === 0 && $token->show() === '') {
            $box = Layout::render('item.methods', ['item' => $page, 'kind' => $kind, 'heading' => false]);

            if ($box === '') {
                return '';
            }

            $box = PageSections::signed(item: $page, variable: $token->name, block: $box);
        } else {
            $box = '';
        }

        return self::draw(name: $token->name, displayData: [
            'kind' => $kind,
            'methodId' => $token->id,
            'methods' => $methods,
            'show' => $token->show(),
            'image' => $token->option('image') === 'yes',
            'box' => $box,
        ]);
    }

    /**
     * One detail of a product as a text shows it, '' when the product has none: a weight, a size or the dimensions with
     * their unit and the page language's decimal mark (0 is none), the manufacturers joined. Public, read-only: an
     * extension that shows a product's detail shows it with the same words. For example a weight of 0.6 on a Greek page
     * reads "0,6 kg", and dimensions of 40, 30 and 5 read "40 x 30 x 5 cm".
     *
     * @param string $detail The detail ({@see TextTokens::DETAILS}).
     * @param array<string, mixed> $details The product's details ({@see ProductDetails}).
     *
     * @since  2.3.0
     */
    public static function detail(string $detail, array $details): string
    {
        return match ($detail) {
            'weight' => $details['weight'] > 0 ? Text::sprintf('COM_ALFA_VARIABLE_UNIT_KG', self::number(value: $details['weight'])) : '',
            'width', 'height', 'depth' => $details[$detail] > 0 ? Text::sprintf('COM_ALFA_VARIABLE_UNIT_CM', self::number(value: $details[$detail])) : '',
            'dimensions' => self::dimensions(details: $details),
            'manufacturer' => implode(', ', (array) $details['manufacturer']),
            default => (string) ($details[$detail] ?? ''),
        };
    }

    /**
     * The sizes the product has, width by height by depth, with their unit; '' when it has none.
     *
     * @param array<string, mixed> $details The product's details.
     *
     * @since  2.3.0
     */
    private static function dimensions(array $details): string
    {
        $sizes = array_values(array_filter([(float) $details['width'], (float) $details['height'], (float) $details['depth']], static fn (float $size): bool => $size > 0));

        return $sizes === [] ? '' : Text::sprintf('COM_ALFA_VARIABLE_UNIT_CM', implode(' x ', array_map(static fn (float $size): string => self::number(value: $size), $sizes)));
    }

    /**
     * A measure as the page's language writes it: its decimal mark, no trailing zeros.
     *
     * @param float $value The measure.
     *
     * @since  2.3.0
     */
    private static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

        return str_replace('.', Text::_('DECIMALS_SEPARATOR'), $text);
    }
}
