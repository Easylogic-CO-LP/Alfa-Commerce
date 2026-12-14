<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Search\PlainText;
use Alfa\Component\Alfa\Site\Service\Cart\MethodCategoryScope;
use Closure;
use InvalidArgumentException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;

defined('_JEXEC') or die;

/**
 * Class AlfaFrontendHelper
 *
 * @since  1.0.0
 */
class AlfaHelper
{
    /**
     * A method's categories keep a line out: it serves only other categories, or does not deliver to one of the line's
     * ({@see MethodCategoryScope}).
     *
     * @since  3.0.0
     */
    public const REFUSED_CATEGORIES = 'categories';

    /**
     * A method's manufacturers keep a line out.
     *
     * @since  3.0.0
     */
    public const REFUSED_MANUFACTURERS = 'manufacturers';

    /**
     * A method's user groups hold none of the visitor's.
     *
     * @since  3.0.0
     */
    public const REFUSED_USERGROUPS = 'usergroups';

    /**
     * A method's users do not include the visitor.
     *
     * @since  3.0.0
     */
    public const REFUSED_USERS = 'users';

    /**
     * A line's own shipping or payment list leaves the method out ({@see ItemMethods}).
     *
     * @since  3.0.0
     */
    public const REFUSED_ITEM = 'item';

    /**
     * A method's places hold not the destination.
     *
     * @since  3.0.0
     */
    public const REFUSED_PLACES = 'places';

    /**
     * A payment method's shipping methods hold not the chosen one.
     *
     * @since  3.0.0
     */
    public const REFUSED_SHIPMENT = 'shipments';

    /**
     * The published, plugin-enabled methods of one kind, read once per request.
     *
     * @var array<string, array>
     * @since  2.0.0
     */
    private static array $loaded = [];

    /**
     * Return the com_alfa component global parameters/settings.
     *
     * @return \Joomla\Registry\Registry The component parameters.
     *
     * @since  1.0.0
     */
    public static function getGeneralSettings()
    {
        $settings = ComponentHelper::getParams('com_alfa');

        return $settings;
    }

    /**
     * The published methods of one kind that apply to a context.
     *
     * Every scope pivot (categories, manufacturers, user groups, users,
     * places and, for payment methods, shipping methods) is an allow-list
     * in which a 0 row means "no restriction". A method is offered when each
     * dimension either holds the wildcard or meets the context. A dimension
     * passed as null is not evaluated: the product page knows no delivery
     * address or chosen shipping method, the checkout evaluates all of them.
     *
     * The full published set is read once per request and kept, decoded, per
     * kind; every call filters its own copy.
     *
     * Category and manufacturer restrictions are whole-order constraints:
     * in a multi-line context ($lines) a restricted method is offered only
     * when EVERY line is admitted; one line outside the restriction removes
     * the method. A single product passes its own scope through
     * $categories / $manufacturers, which is the one-line case of the same
     * rule. A context with no line at all is admitted by unrestricted
     * methods only. The categories are judged by MethodCategoryScope: a
     * listed category covers its subcategories, and a shipping method's
     * excluded categories refuse a line that lies inside one of them.
     *
     * A line's own shipping or payment list (ItemMethods: the product's
     * chosen methods, or its variant's) admits a method of its kind only when
     * it names it; a line with no list admits every method. So a cart is
     * offered the methods every line allows, and nothing when its lines share
     * none.
     *
     * @param array $categories Category ids of the single product in scope (ignored when $lines is given).
     * @param array $manufacturers Manufacturer ids of the single product in scope (ignored when $lines is given).
     * @param array $usergroups The visitor's user group ids.
     * @param int $userId The visitor's user id, 0 for a guest.
     * @param string $baseTable 'payment' or 'shipment'.
     * @param array|Closure|null $placeIds The delivery place and its ancestors; null = not
     *                                     evaluated. A Closure is called with each method row and
     *                                     answers for THAT method, so a method reading the
     *                                     destination from a field of its own is filtered against
     *                                     the same chain it will later be quoted and placed against.
     * @param int|null $shipmentId The chosen shipping method, 0 when none is chosen; null = not evaluated (payment methods only).
     * @param array|null $lines Per-line scopes of a cart, [['categories' => int[], 'manufacturers' => int[],
     *                          'shipments' => int[], 'payments' => int[]], ...], shipments and payments being the
     *                          line's own lists ([] for every method); null = the single product scope.
     * @param bool $categoryScope False to leave the category lists out of the question: the methods every other scope
     *                            offers, so the reasons a cart's goods keep one off can be told (CartMethods).
     * @param bool $itemScope False to leave the lines' own method lists out of the question, for the same reasons.
     *
     * @return array The offered methods keyed by id, in administration order.
     *
     * @since  1.0.0
     */
    public static function getFilteredMethods($categories, $manufacturers, $usergroups, $userId, $baseTable = 'payment', array|Closure|null $placeIds = null, ?int $shipmentId = null, ?array $lines = null, bool $categoryScope = true, bool $itemScope = true)
    {
        $scopes = $lines ?? [['categories' => (array) $categories, 'manufacturers' => (array) $manufacturers]];

        // No line to admit: only unrestricted methods qualify.
        if ($scopes === []) {
            $scopes = [['categories' => [], 'manufacturers' => []]];
        }

        $offered = [];

        foreach (self::loadedMethods($baseTable) as $id => $method) {
            $refusals = self::methodRefusals(
                method:        $method,
                baseTable:     $baseTable,
                lines:         $scopes,
                usergroups:    (array) $usergroups,
                userId:        (int) $userId,
                placeIds:      $placeIds,
                shipmentId:    $shipmentId,
                categoryScope: $categoryScope,
                itemScope:     $itemScope,
            );

            if ($refusals === []) {
                $offered[$id] = $method;
            }
        }

        return $offered;
    }

    /**
     * What keeps a published method of one kind from a context, every reason of it in the order they are judged
     * (REFUSED_* codes); empty when the method is offered. The one judge of the method lists
     * ({@see self::getFilteredMethods()}), and of the reasons the product page's sections are said to leave a method out
     * (a section's Try on a product): a method is never offered by one and refused by the other.
     *
     * Category and manufacturer restrictions are whole-order constraints: one line outside them refuses the method. A
     * line's own shipping or payment list refuses a method of its kind it does not name. A dimension passed as null is
     * not judged: the destination ($placeIds) and, for a payment method, the chosen shipping method ($shipmentId).
     *
     * @param object $method The loaded method ({@see self::getPublishedMethods()}).
     * @param string $baseTable 'payment' or 'shipment'.
     * @param array $lines Per-line scopes, [['categories' => int[], 'manufacturers' => int[], 'shipments' => int[],
     *                     'payments' => int[]], ...].
     * @param array $usergroups The visitor's user group ids.
     * @param int $userId The visitor's user id, 0 for a guest.
     * @param array|Closure|null $placeIds The delivery place and its ancestors, a Closure answering per method, or null.
     * @param int|null $shipmentId The chosen shipping method, 0 for none; null = not judged.
     * @param bool $categoryScope False to leave the category lists out of the question.
     * @param bool $itemScope False to leave the lines' own method lists out of the question.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    public static function methodRefusals(
        object $method,
        string $baseTable,
        array $lines,
        array $usergroups,
        int $userId,
        array|Closure|null $placeIds = null,
        ?int $shipmentId = null,
        bool $categoryScope = true,
        bool $itemScope = true,
    ): array {
        $refusals = [];

        foreach ($lines as $line) {
            if (!self::scopeAllows($method->manufacturers ?? null, (array) ($line['manufacturers'] ?? []))) {
                $refusals[] = self::REFUSED_MANUFACTURERS;

                break;
            }
        }

        if ($categoryScope && MethodCategoryScope::of($method)->refused($lines) !== []) {
            $refusals[] = self::REFUSED_CATEGORIES;
        }

        if (!self::scopeAllows($method->usergroups ?? null, $usergroups)) {
            $refusals[] = self::REFUSED_USERGROUPS;
        }

        if (!self::scopeAllows($method->users ?? null, [$userId])) {
            $refusals[] = self::REFUSED_USERS;
        }

        // A method a line's product or variant is not shipped, or paid, with.
        $kind = MethodKind::tryFrom($baseTable);

        if ($kind !== null && $itemScope && ItemMethods::refused($kind, (int) $method->id, $lines) !== []) {
            $refusals[] = self::REFUSED_ITEM;
        }

        // PER METHOD WHEN THE CALLER CAN ANSWER PER METHOD. A shop has one destination, but a single carrier may read its
        // own (a locker network asks where the LOCKER is), and the method is judged against that method's chain, not
        // the shop's, or it is offered a carrier it will refuse at the quote (or hides one it would have carried).
        $places = $placeIds instanceof Closure ? $placeIds($method) : $placeIds;

        if ($places !== null && !self::scopeAllows($method->places ?? null, $places)) {
            $refusals[] = self::REFUSED_PLACES;
        }

        // A payment method restricted to shipping methods needs one of them chosen: with none chosen, or a cart that
        // does not ship, only its wildcard row can match.
        if ($baseTable === 'payment' && $shipmentId !== null && !self::scopeAllows($method->shipments ?? null, $shipmentId > 0 ? [$shipmentId] : [])) {
            $refusals[] = self::REFUSED_SHIPMENT;
        }

        return $refusals;
    }

    /**
     * Every published method of one kind whose plugin is enabled: the set a
     * cart could ever offer, before any narrowing by lines, audience,
     * destination or carrier.
     *
     * FOR WHAT MUST NOT DEPEND ON THE CART. The cart page declares each
     * method plugin's assets from this list rather than from the offer: the
     * offer narrows as the shopper types an address or removes a line, and a
     * script cannot be added to a page after its head is compiled. This list
     * changes only when the merchant publishes something.
     *
     * @param string $baseTable 'payment' or 'shipment'.
     *
     * @return array The methods keyed by id, in administration order.
     *
     * @since  2.0.0
     */
    public static function getPublishedMethods(string $baseTable): array
    {
        return self::loadedMethods($baseTable);
    }

    /**
     * One read per kind per request, shared by every filter over it.
     *
     * @param string $baseTable 'payment' or 'shipment'.
     *
     *
     * @since  2.0.0
     */
    private static function loadedMethods(string $baseTable): array
    {
        return self::$loaded[$baseTable] ??= self::loadMethods($baseTable);
    }

    /**
     * Whether an allow-list admits a context: it holds the wildcard row (0)
     * or shares at least one id with the context. A method with no row at
     * all on a dimension admits nothing.
     *
     * @param string|null $allowed The pivot ids as a comma list, as read by loadMethods().
     * @param array $given The context ids.
     *
     * @return bool True when the context is admitted.
     *
     * @since  1.0.0
     */
    private static function scopeAllows(?string $allowed, array $given): bool
    {
        if ($allowed === null || $allowed === '') {
            return false;
        }

        $allowedIds = array_map('intval', explode(',', $allowed));

        if (in_array(0, $allowedIds, true)) {
            return true;
        }

        return array_intersect($allowedIds, array_map('intval', $given)) !== [];
    }

    /**
     * Read every published method of one kind with each scope pivot as a
     * comma list (one correlated subquery per pivot, so a method with many
     * rows on several pivots never multiplies) and its settings decoded.
     *
     * @param string $baseTable 'payment' or 'shipment'.
     *
     * @return array The methods keyed by id, in administration order.
     *
     * @since  1.0.0
     */
    private static function loadMethods(string $baseTable): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('m.*')
            ->from($db->quoteName('#__alfa_' . $baseTable . 's', 'm'))
            ->where('m.state = 1')
            ->order('m.ordering ASC, m.id ASC');

        $pivots = [
            'categories' => ['#__alfa_' . $baseTable . '_categories', 'category_id'],
            'manufacturers' => ['#__alfa_' . $baseTable . '_manufacturers', 'manufacturer_id'],
            'users' => ['#__alfa_' . $baseTable . '_users', 'user_id'],
            'usergroups' => ['#__alfa_' . $baseTable . '_usergroups', 'usergroup_id'],
            'places' => ['#__alfa_' . $baseTable . '_places', 'place_id'],
        ];

        // The categories a shipping method does not deliver (MethodCategoryScope).
        if ($baseTable === 'shipment') {
            $pivots['excluded_categories'] = ['#__alfa_shipment_excluded_categories', 'category_id'];
        }

        if ($baseTable === 'payment') {
            $pivots['shipments'] = ['#__alfa_payment_shipments', 'shipment_id'];
            // The tax rules the method's fee is taxed with (PaymentFee).
            $pivots['fee_taxes'] = ['#__alfa_payment_fee_taxes', 'tax_id'];
        }

        foreach ($pivots as $alias => [$table, $column]) {
            MultilingualHelper::addRelatedIdsToQuery(
                query:         $query,
                mainAlias:     'm',
                mainPk:        'id',
                junctionTable: $table,
                junctionFk:    $baseTable . '_id',
                junctionValue: $column,
                selectAlias:   $alias,
            );
        }

        // Name and description in the active language (1:1 join).
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'm',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_' . $baseTable . 's',
            langPrimaryColumn: 'id_' . $baseTable,
            fields:            ['name', 'description'],
        );

        $methods = $db->setQuery($query)->loadObjectList('id') ?: [];

        // ONE shape for a method's settings everywhere: the administration
        // model hands `params` back decoded, so this path decodes too, and a
        // plugin reading $event->getMethod()->params never has to ask which
        // shape it holds. json_decode(), never Registry: Registry throws on
        // malformed JSON (one corrupt row would take every product and
        // checkout page down) and INI-parses text that is not JSON at all.
        foreach ($methods as $method) {
            $method->params = json_decode((string) $method->params, true) ?: [];
            $method->shipments ??= null;
        }

        // A METHOD WHOSE PLUGIN IS SWITCHED OFF IS NOT A METHOD.
        //
        // Two separate switches decide whether a method exists commercially and
        // this query only ever read one of them: `m.state` is the merchant
        // publishing the METHOD, while #__extensions.enabled is the merchant
        // enabling the PLUGIN that implements it. Disabling a gateway plugin
        // removed it from the admin type dropdown and reddened the setup
        // checklist, but left its published method row offered on the cart,
        // selectable, priced, and booted at placement, while the return and
        // webhook endpoints were already correctly closed against exactly this
        // (see Controller/PaymentController's isEnabled guard). The outbound
        // half stayed open, so a buyer could be sent to a withdrawn gateway,
        // pay, and come back to a dead endpoint.
        //
        // The plugin helper's isAvailable() is the same authority those endpoints
        // use (Joomla's list, cached for the request): it answers false for a
        // plugin that is disabled, uninstalled or in the wrong group alike, so
        // this fails closed on all three, and on a type that names no plugin.
        $group = 'alfa-' . $baseTable . 's';
        $plugins = AlfaPluginHelper::get();

        return array_filter(
            $methods,
            static function ($method) use ($plugins, $group): bool {
                try {
                    return $plugins->isAvailable(PluginId::from($group, (string) ($method->type ?? '')));
                } catch (InvalidArgumentException) {
                    return false;
                }
            },
        );
    }

    /**
     * A text the shop wrote (a product's short or full description, a category's or a manufacturer's description) as
     * it may be shown where the content plugins do not run on it, which is everywhere but the text's own page: a list,
     * a module, a search result, the search index. Its HTML is kept, and every tag someone reads is taken out
     * ({@see PluginTokens::strip()}): the shop's codes, Joomla's own tags and the codes an extension declares, so such a
     * place never shows them as typed; any other text in braces stays. The text's own page runs the plugins instead.
     *
     * @param string $html The text, HTML, as written.
     *
     * @since  3.0.0
     */
    public static function withoutPluginTokens(string $html): string
    {
        return PluginTokens::strip(html: $html);
    }

    /**
     * A text the shop wrote as plain words: a page's meta description for a record that has none of its own (a
     * product's short description, a category's or a manufacturer's description), or a line of it where only plain
     * words are shown (a search result). It is made from the text as written, never from what the content plugins
     * make of it, with the plugins' tokens taken out first ({@see self::withoutPluginTokens()}), so neither a token nor
     * what a plugin would print in its place shows; then the scripts, styles, comments and tags go, what the editor
     * wrote as an entity reads as its letter (300&nbsp;ml is 300 ml, &euro;5 is €5) and the spaces are collapsed. Every
     * other letter and sign stays as typed, but < and >, so the words print as text wherever a template puts them. ''
     * when nothing is left.
     *
     * @param string $text The text, HTML, as written.
     *
     * @since  3.0.0
     */
    public static function metaDescription(string $text): string
    {
        $words = self::withoutTags(html: self::withoutScripts(html: self::withoutPluginTokens(html: $text)));

        return PlainText::collapse(str_replace(['<', '>', "\u{00A0}"], ' ', html_entity_decode($words, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * An HTML text without its scripts, its styles and its comments, what they hold included.
     *
     * @param string $html The text, HTML.
     *
     * @since  3.0.0
     */
    private static function withoutScripts(string $html): string
    {
        return (string) preg_replace([
            '@<script[^>]*?>.*?</script>@si', // Remove scripts
            '@<style[^>]*?>.*?</style>@siU',  // Remove styles
            '@<![\s\S]*?--[ \t\n\r]*>@',       // Remove HTML comments
        ], '', $html);
    }

    /**
     * An HTML text without its tags: a block or a line break leaves a space, so the words on its two sides stay apart.
     *
     * @param string $html The text, HTML.
     *
     * @since  3.0.0
     */
    private static function withoutTags(string $html): string
    {
        $html = (string) preg_replace('/<br\s*\/?>/i', ' ', $html);
        $html = (string) preg_replace('/<\/(p|div|h[1-6]|li|tr|td|th|blockquote|pre)>/i', ' ', $html);

        return strip_tags($html);
    }

    /**
     * Normalise an HTML string to plain, search-friendly text.
     * Optionally strips scripts/styles/comments and remaining tags (block elements become spaces),
     * replaces disallowed characters with spaces, optionally drops isolated punctuation, then collapses
     * whitespace.
     *
     * @param string $html The HTML/text to clean.
     * @param bool $removeTags Strip remaining HTML tags when true.
     * @param bool $removeScripts Strip <script>/<style> blocks and HTML comments when true.
     * @param bool $removeIsolatedPunctuation Remove standalone punctuation characters when true.
     *
     * @return string The cleaned, whitespace-collapsed text.
     *
     * @since  1.0.0
     */
    public static function cleanContent(
        string $html,
        bool $removeTags = false,
        bool $removeScripts = false,
        bool $removeIsolatedPunctuation = false,
    ): string {
        mb_internal_encoding('UTF-8');

        // Optionally remove <script>, <style>, and comments
        if ($removeScripts) {
            $html = self::withoutScripts(html: $html);
        }

        // Optionally remove remaining HTML tags
        if ($removeTags) {
            $html = self::withoutTags(html: $html);
        }

        // Replace non-letter/number characters (except punctuation) with spaces
        $pattern = '/[^\p{L}\p{N}\'\"\.\!\?\;\,\/\-\:\&@]+/u';
        $html = preg_replace($pattern, ' ', $html);

        // Optionally remove isolated punctuation "words"
        if ($removeIsolatedPunctuation) {
            $html = preg_replace('/\s*[\.\!\?\;\,\/\-\:\&@]\s*/u', ' ', $html);
        }

        // Collapse multiple spaces and trim
        $html = preg_replace('/\s\s+/u', ' ', $html);

        return trim($html);
    }
}
