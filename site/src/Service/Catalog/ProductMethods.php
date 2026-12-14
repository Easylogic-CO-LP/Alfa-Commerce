<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\Factory;
use WeakMap;

/**
 * The payment or shipping methods a text names ({apayment}, {ashipping}), each with the picture the shop set for it.
 *
 * On a product's page: the methods that apply to the product and to the visitor, as the product model judged them when
 * it read the product ({@see self::judge()}). A method's own switch for the product page (show_on_product) governs the
 * block alone, the buy box's or the one a text prints whole ({@see self::inBlock()}), and the page's lists of methods
 * hold the block's, as they did before 2.3.0 ($item->payment_methods, $item->shipment_methods): a code that names a
 * method by its number shows it whatever that switch says, while the product and the visitor can use it (the owner's
 * decision 1, b, ruling R2), and reads it here, never from those lists. A method that does not apply is never shown,
 * whatever names it. In any other text, which names no product: the methods that apply to every product and to the
 * visitor (no category, manufacturer or product list of theirs keeps one out), whatever their setting for the product
 * page, since that page is not drawn.
 *
 *   a product page, Card (switch on) and Bank (switch off): {apayment} -> Card; {apayment 2} (Bank) -> Bank
 *
 * @since  3.0.0
 */
final class ProductMethods
{
    /** The payment methods. */
    public const PAYMENT = 'payment';

    /** The shipping methods. */
    public const SHIPMENT = 'shipment';

    /**
     * The methods of a text of no product, read in this request, by kind.
     *
     * @var array<string, list<object>>
     *
     * @since  3.0.0
     */
    private static array $shopWide = [];

    /**
     * By product, as the product model read it, the methods of each kind that apply to it and to its visitor, keyed by
     * number as AlfaHelper::getFilteredMethods() gives them ({@see self::judge()}).
     *
     * @var WeakMap<object, array<string, array>>|null
     *
     * @since  3.0.0
     */
    private static ?WeakMap $judged = null;

    /**
     * The methods of one kind that apply to a product and to its visitor, keyed by number in the shop's order: those
     * the visitor's groups admit and the product's categories, manufacturers and own list of the kind leave in
     * ({@see AlfaHelper::getFilteredMethods()}, the product being the one line of their scope). The question the
     * product model asks when it reads a product, whatever its own switch for the product page; the answer is kept for
     * that product, for the codes of its page ({@see self::of()}).
     *
     * @param object $item The product as the product model reads it.
     * @param string $kind {@see self::PAYMENT} or {@see self::SHIPMENT}.
     * @param list<int> $groups The visitor's user groups.
     * @param int $userId The visitor, 0 for a guest.
     *
     * @return array The methods keyed by number, in the shop's order.
     *
     * @since  3.0.0
     */
    public static function judge(object $item, string $kind, array $groups, int $userId): array
    {
        $kind = $kind === self::SHIPMENT ? self::SHIPMENT : self::PAYMENT;
        $methods = AlfaHelper::getFilteredMethods(
            categories:    [],
            manufacturers: [],
            usergroups:    $groups,
            userId:        $userId,
            baseTable:     $kind,
            lines:         [self::line($item)],
        );

        self::$judged ??= new WeakMap();
        self::$judged[$item] = [$kind => $methods] + (self::$judged[$item] ?? []);

        return $methods;
    }

    /**
     * The methods of one kind that apply, in the shop's order, each with its picture (image, null without one): on a
     * product's page every one that applies to the product and the visitor, as the product model judged them
     * ({@see self::judge()}), whatever its own switch for the page (a code chooses among them, {@see self::forCode()});
     * nothing for a product the product model did not read. In a text of no product every one that applies to every
     * product.
     *
     * @param string $kind {@see self::PAYMENT} or {@see self::SHIPMENT}.
     * @param object|null $item The product whose page is drawn; null for a text of no product.
     *
     * @return list<object> Each method: id, name, description, image and the rest of its row.
     *
     * @since  3.0.0
     */
    public static function of(string $kind, ?object $item): array
    {
        $kind = $kind === self::SHIPMENT ? self::SHIPMENT : self::PAYMENT;

        if ($item !== null) {
            $judged = self::$judged !== null && isset(self::$judged[$item]) ? self::$judged[$item] : [];

            return self::withImages(kind: $kind, methods: array_values($judged[$kind] ?? []));
        }

        if (!isset(self::$shopWide[$kind])) {
            $user = Factory::getApplication()->getIdentity();
            self::$shopWide[$kind] = $user === null ? [] : self::withImages(kind: $kind, methods: array_values(AlfaHelper::getFilteredMethods(
                categories:    [],
                manufacturers: [],
                usergroups:    PriceContext::customerGroups(customer: $user),
                userId:        (int) $user->id,
                baseTable:     $kind,
                lines:         [],
            )));
        }

        return self::$shopWide[$kind];
    }

    /**
     * The description the shop wrote for a method, as every place of the storefront prints it beside the method's
     * title (core's row of a block, the codes {apayment 2} and show=content, the checkout's choice of methods):
     * escaped, its spaces around it dropped, its line breaks kept; '' for a method without one. It goes wherever the
     * title goes, so a customer reads the same of a method on the product page and at the checkout.
     *
     *   "Pay on delivery.\nCash or card." -> Pay on delivery.<br />\nCash or card.
     *
     * @param object $method The method (description).
     *
     * @since  3.0.0
     */
    public static function descriptionHtml(object $method): string
    {
        $description = trim((string) ($method->description ?? ''));

        return $description === '' ? '' : nl2br(htmlspecialchars($description, ENT_QUOTES, 'UTF-8'));
    }

    /**
     * The methods a code of a text shows, of those that apply ({@see self::of()}): the one it names by its number,
     * whatever its own switch for the product page; without a number, on a product's page the block's
     * ({@see self::inBlock()}), in a text of no product every one. A number no method that applies has shows nothing.
     *
     * @param array<object> $methods The methods that apply, of the code's kind.
     * @param int $id The number the code names; 0 for none.
     * @param bool $onProductPage Whether the text is on a product's page.
     *
     * @return list<object>
     *
     * @since  3.0.0
     */
    public static function forCode(array $methods, int $id, bool $onProductPage): array
    {
        if ($id > 0) {
            return array_values(array_filter($methods, static fn (mixed $method): bool => \is_object($method) && (int) ($method->id ?? 0) === $id));
        }

        return array_values($onProductPage ? self::inBlock($methods) : $methods);
    }

    /**
     * The methods of a product page's block of one kind, of those that apply to the product: each set to show on the
     * product page by its own switch (show_on_product), in the order and with the keys given. The block is the buy
     * box's, or the one a text prints whole ({apayment}, {ashipping}); the page's lists of methods hold it, keyed by
     * number ($item->payment_methods, $item->shipment_methods).
     *
     * @param array<object> $methods The methods that apply, of one kind.
     *
     * @return array<int|string, object>
     *
     * @since  3.0.0
     */
    public static function inBlock(array $methods): array
    {
        return array_filter($methods, static fn (mixed $method): bool => \is_object($method) && !empty($method->show_on_product));
    }

    /**
     * The product as the method lists judge it, one line of the methods' scope: its categories, its manufacturers and
     * its own shipping and payment lists ({@see ItemMethods::allowed()}, [] for every method). The product page offers
     * the methods that admit it ({@see AlfaHelper::getFilteredMethods()}), and a section's Try on a product tells why
     * one does not.
     *
     * @param object $item The product as its page reads it (categories and manufacturers by id, shipment_scope and
     *                     payment_scope).
     *
     * @return array{categories: int[], manufacturers: int[], shipments: int[], payments: int[]}
     *
     * @since  3.0.0
     */
    public static function line(object $item): array
    {
        return [
            'categories'    => array_map('intval', array_keys((array) ($item->categories ?? []))),
            'manufacturers' => array_map('intval', array_keys((array) ($item->manufacturers ?? []))),
            'shipments'     => ItemMethods::allowed($item->{MethodKind::Shipment->scopeProperty()} ?? null, null),
            'payments'      => ItemMethods::allowed($item->{MethodKind::Payment->scopeProperty()} ?? null, null),
        ];
    }

    /**
     * Forget what this request read, between the runs of a test.
     *
     * @since  3.0.0
     */
    public static function forget(): void
    {
        self::$shopWide = [];
        self::$judged = null;
    }

    /**
     * The methods, each a copy carrying its picture: the first image the shop set for it, read in one call.
     *
     * @param string $kind The kind.
     * @param list<object> $methods The methods.
     *
     * @return list<object>
     *
     * @since  3.0.0
     */
    private static function withImages(string $kind, array $methods): array
    {
        if ($methods === []) {
            return [];
        }

        $media = (array) MediaHelper::getMediaData(origin: $kind, itemIDs: array_map(static fn (object $method): int => (int) $method->id, $methods));
        $out = [];

        foreach ($methods as $method) {
            $rows = $media[(int) $method->id] ?? null;
            $copy = clone $method;
            $copy->image = \is_array($rows) && isset($rows[0]) && \is_object($rows[0]) ? $rows[0] : null;
            $out[] = $copy;
        }

        return $out;
    }
}
