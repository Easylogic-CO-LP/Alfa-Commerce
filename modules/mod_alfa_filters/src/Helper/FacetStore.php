<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaFilters\Site\Helper;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use stdClass;
use Throwable;

\defined('_JEXEC') or die;

/**
 * The panel's counts, stored per filter state and context, so a page whose panel was counted before for the same state
 * is not counted again: every figure the panel reads over the narrowed list (the manufacturers, labels and discount
 * rules it reaches, the item fields' values and their groups, availability, the price range, the number of products).
 * The category tree keeps a store of its own (CategoryHelper).
 *
 * THE KEY is the items model's (ItemsModel::getFacetKey()): every filter state the facets are read under and the
 * context that changes them (the language, what the visitor may see, the prices they read, the stock settings,
 * whether the shop sells online, the shop's Options), with what this panel counts (counts shown, discount rules shown).
 * Every filters module on the site with the same answers shares an entry.
 *
 * CURRENT. An entry is served while the catalogue revision and the inventory version are the ones it was counted
 * under (ItemsModel::getFacetStamp()), which move after every committed change of the products, their prices, fields,
 * labels, discount rules, categories and manufacturers, and of stock, and for MAX_AGE seconds at most.
 *
 * BOUNDED. The entries live in SLOTS places, a key's place read from the key itself: an entry carries its whole key,
 * so a state that lands on a place another holds is counted and takes the place, and the store never holds more than
 * SLOTS entries however many states shoppers reach.
 *
 * Within a request the answer is kept for every caller (the dispatcher asks three times: its script checks and its
 * layout). The store follows the shop's caching switch (Options, Enable cache); off, only the request's own answer is
 * kept.
 *
 * @since  2.3.0
 */
final class FacetStore
{
    /**
     * The longest time, in seconds, a stored entry is served: a freshness rule. It bounds what moves neither number,
     * a product's publishing window or the new products' window opening or closing as time passes, and a change whose
     * number did not move. The same bound as the category tree's stored counts (CategoryHelper::COUNT_TREE_MAX_AGE),
     * so the panel's figures and the tree's are never apart for longer.
     *
     * @var int
     *
     * @since  2.3.0
     */
    public const MAX_AGE = 300;

    /**
     * The most entries the store holds: a safety limit on its size. Past it a state takes the place of the one in its
     * slot and is counted again on its next page; it never changes a figure.
     *
     * @var int
     *
     * @since  2.3.0
     */
    public const SLOTS = 256;

    /**
     * Joomla's cache group of the entries.
     *
     * @var string
     *
     * @since  2.3.0
     */
    public const GROUP = 'mod_alfa_filters';

    /**
     * The answers of this request, by their whole key.
     *
     * @var array<string, array>
     *
     * @since  2.3.0
     */
    private static array $answers = [];

    /**
     * The cache, made once a request; false when the shop's caching is off or it cannot be made.
     *
     * @since  2.3.0
     */
    private static CallbackController|false|null $cache = null;

    /**
     * The counts of the items model's current state: this request's answer, else the stored one while it is current,
     * else counted now and stored.
     *
     * @param object $model The items model (getFacetKey(), getFacetStamp()).
     * @param array $counts What the panel counts, as a key's part ([counts shown, discount rules shown]).
     * @param callable $count fn(): array, the counting.
     *
     * @since  2.3.0
     */
    public static function counted(object $model, array $counts, callable $count): array
    {
        $key = md5(serialize([$model->getFacetKey(), $counts]));

        if (isset(self::$answers[$key])) {
            return self::$answers[$key];
        }

        $cache = self::cache();

        if ($cache === false) {
            return self::$answers[$key] = $count();
        }

        $stamp = $model->getFacetStamp();
        $id = 'facets_' . (hexdec(substr($key, 0, 6)) % self::SLOTS);
        $entry = self::read(cache: $cache, id: $id);

        if (
            \is_array($entry)
            && ($entry['key'] ?? null) === $key
            && ($entry['stamp'] ?? null) === $stamp
            && \is_array($entry['counts'] ?? null)
            && time() - (int) ($entry['built'] ?? 0) >= 0
            && time() - (int) ($entry['built'] ?? 0) <= self::MAX_AGE
        ) {
            return self::$answers[$key] = $entry['counts'];
        }

        // Counted after the stamp was read: a change committed meanwhile moves the stamp past this entry.
        $counted = $count();

        try {
            $cache->store(data: ['key' => $key, 'stamp' => $stamp, 'built' => time(), 'counts' => $counted], id: $id);
        } catch (Throwable) {
            // Not stored: counted again on the next page, never a different figure.
        }

        return self::$answers[$key] = $counted;
    }

    /**
     * This request's answer for the items model's current state, whatever the panel counts; null before any.
     *
     * @param object $model The items model.
     *
     * @since  2.3.0
     */
    public static function answered(object $model): ?array
    {
        if (self::$answers === []) {
            return null;
        }

        $facetKey = $model->getFacetKey();

        foreach ([[true, true], [true, false], [false, true], [false, false]] as $counts) {
            $key = md5(serialize([$facetKey, $counts]));

            if (isset(self::$answers[$key])) {
                return self::$answers[$key];
            }
        }

        return null;
    }

    /**
     * An entry as stored, or null when there is none or it is unreadable.
     *
     * @param CallbackController $cache The cache.
     * @param string $id The slot.
     *
     * @since  2.3.0
     */
    private static function read(CallbackController $cache, string $id): ?array
    {
        try {
            $stored = $cache->cache->get(id: $id);
        } catch (Throwable) {
            return null;
        }

        $entry = \is_string($stored) ? @unserialize(trim($stored), ['allowed_classes' => [stdClass::class]]) : false;

        return \is_array($entry) ? $entry : null;
    }

    /**
     * The cache, or false when the shop's caching is off or Joomla cannot make it.
     *
     * @since  2.3.0
     */
    private static function cache(): CallbackController|false
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        if (!(bool) ComponentHelper::getParams('com_alfa')->get('enable_cache', 1)) {
            return self::$cache = false;
        }

        try {
            return self::$cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('callback', [
                'defaultgroup' => self::GROUP,
                'lifetime' => (int) ceil(self::MAX_AGE / 60),
                'caching' => true,
                'storage' => null,
            ]);
        } catch (Throwable) {
            return self::$cache = false;
        }
    }
}
