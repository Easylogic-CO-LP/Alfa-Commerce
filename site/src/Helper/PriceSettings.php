<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\User\User;

defined('_JEXEC') or die;

/**
 * Price Settings Helper
 *
 * Manages price visibility settings with user group resolution and global fallback.
 * Implements static caching to minimize database queries and comprehensive error
 * handling to ensure zero runtime failures.
 *
 * Entry points: get() resolves the current user's settings, minimal() is the
 * final-price-only preset, and make() returns a PriceSettingsBuilder for
 * per-element control.
 *
 * @since  1.0.0
 */
class PriceSettings
{
    /**
     * Static cache for resolved user settings
     * Key format: 'u{userId}'
     *
     * @var array
     * @since  1.0.0
     */
    private static $userCache = [];

    /**
     * Static cache for global component settings
     *
     * @var array|null
     * @since  1.0.0
     */
    private static $globalCache = null;

    /**
     * Database field names for all price visibility settings
     * Public for builder class access
     *
     * @var array
     * @since  1.0.0
     */
    public const FIELDS = [
        'base_price_show',
        'base_price_show_label',
        'base_price_with_discounts_show',
        'base_price_with_discounts_show_label',
        'discount_amount_show',
        'discount_amount_show_label',
        'tax_amount_show',
        'tax_amount_show_label',
        'base_price_with_tax_show',
        'base_price_with_tax_show_label',
        'final_price_show',
        'final_price_show_label',
        'price_breakdown_show',
    ];

    // Primary API

    /**
     * Get price settings for specified user
     *
     * Resolution order:
     * 1. User group settings (if configured)
     * 2. Global component settings (fallback)
     *
     * Results are cached statically for the duration of the request.
     *
     * @param int|null $userId User ID (null for current user)
     *
     * @return array Complete settings array with all field values
     * @since  1.0.0
     */
    public static function get(?int $userId = null): array
    {
        $user = null;

        // Resolve user ID
        if ($userId === null) {
            try {
                $user = Factory::getApplication()->getIdentity();
                $userId = $user->id ?? 0;
            } catch (Exception $e) {
                self::log('Failed to get current user', $e);
                $userId = 0;
            }
        }

        // Check cache
        $cacheKey = 'u' . $userId;
        if (isset(self::$userCache[$cacheKey])) {
            return self::$userCache[$cacheKey];
        }

        // Resolve from user groups: the visitor as already loaded, or the
        // account the caller named.
        $settings = self::resolveUserGroup(customer: $user ?? new User(identifier: (int) $userId));

        // Cache and return
        self::$userCache[$cacheKey] = $settings;
        return $settings;
    }

    /**
     * Get global component settings
     *
     * Loads from component configuration and caches for request duration. A setting
     * the Options do not hold is read as their form's default.
     *
     * @return array Global settings array
     * @since  1.0.0
     */
    private static function global(): array
    {
        if (self::$globalCache !== null) {
            return self::$globalCache;
        }

        try {
            $params = ComponentHelper::getParams('com_alfa');
            $settings = [];

            foreach (self::FIELDS as $field) {
                $settings[$field] = (int) $params->get($field, ComponentOptions::defaults()[$field]);
            }

            self::$globalCache = $settings;
            return $settings;
        } catch (Exception $e) {
            self::log('Failed to load global settings', $e);
            return self::defaults();
        }
    }

    /**
     * Whether a price block drawn with these settings puts its saving on the net basis: the block shows a net figure
     * (the base or the subtotal) and the saving's row, placed after the base, sits beside a net figure, never right
     * above the price with tax or the total. Such a block shows the net saving first; any other shows the
     * tax-included saving. The price block draws its saving rows by it, and the catalogue's saving filter and sort
     * compare the saving on the same basis, so a shopper filters and sorts by the saving they read on the card.
     *
     * @param array $settings The visibility settings (get()).
     *
     * @since  2.3.0
     */
    public static function netSaving(array $settings): bool
    {
        $showBase = !empty($settings['base_price_show']);
        $showSubtotal = !empty($settings['base_price_with_discounts_show']);

        return ($showBase || $showSubtotal)
            && ($showSubtotal || (empty($settings['base_price_with_tax_show']) && empty($settings['final_price_show'])));
    }

    // Preset methods

    /**
     * Minimal preset configuration
     *
     * Shows only the final price without label.
     * Suitable for compact displays such as sidebar widgets or product cards.
     *
     * @return array Settings array
     * @since  1.0.0
     */
    public static function minimal(): array
    {
        $settings = self::hideAll();
        $settings['final_price_show'] = 1;
        $settings['final_price_show_label'] = 0;
        return $settings;
    }

    // Builder pattern

    /**
     * Create fluent settings builder
     *
     * Provides chainable API for fine-grained control over price visibility.
     *
     * @return PriceSettingsBuilder Builder instance
     * @since  1.0.0
     */
    public static function make(): PriceSettingsBuilder
    {
        return new PriceSettingsBuilder();
    }

    // Internal resolution methods

    /**
     * Resolve settings from user group configuration
     *
     * Queries user group price settings table and merges with global settings.
     * A group's settings reach every customer who holds the group: its own
     * members, the members of every group under it and, for the guest group
     * and the groups above it, a visitor with no account. Among several such
     * groups with settings enabled, the NEAREST decides: the deepest in the
     * group tree (the customer's own group before its parent, Public last),
     * and between two at the same depth, in unrelated branches, the higher id.
     * Falls back to global settings on any failure.
     *
     * @param User $customer The customer whose groups decide.
     *
     * @return array Resolved settings array
     * @since  1.0.0
     */
    private static function resolveUserGroup(User $customer): array
    {
        try {
            $groups = PriceContext::customerGroups(customer: $customer);

            if (empty($groups)) {
                return self::global();
            }

            $db = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
                ->select($db->quoteName(['usergroup_id', 'prices_display']))
                ->from('#__alfa_usergroups')
                ->whereIn($db->quoteName('usergroup_id'), $groups)
                ->where('prices_enable = 1')
                ->order([$db->quoteName('usergroup_id'), $db->quoteName('id')]);
            $displays = KeyedColumn::read(db: $db, query: $query, key: 'usergroup_id', column: 'prices_display');

            if ($displays === []) {
                return self::global();
            }

            // The nearest group with settings of its own: the deepest in the tree,
            // then the higher id. The tree is read only when there is a choice.
            $nearest = array_key_last($displays);

            if (\count($displays) > 1) {
                $depth = array_map('count', PriceContext::groupLineages(groupIds: array_keys($displays)));
                $rank = static fn (int $groupId): array => [$depth[$groupId] ?? 0, $groupId];
                $nearest = array_reduce(
                    array_keys($displays),
                    static fn (?int $best, int $groupId): int => $best === null || $rank($groupId) > $rank($best) ? $groupId : $best,
                );
            }

            $pricesDisplay = $displays[$nearest];

            if (!$pricesDisplay) {
                return self::global();
            }

            $groupSettings = json_decode($pricesDisplay, true);

            if (!is_array($groupSettings)) {
                return self::global();
            }

            return self::merge($groupSettings, self::global());
        } catch (Exception $e) {
            self::log('Failed to resolve user group settings', $e);
            return self::global();
        }
    }

    /**
     * A display's own choices over the display they inherit: the one way the shop puts them together, for a customer
     * group over the shop's Options (resolveUserGroup()) and for anything else that keeps its own choices over the
     * visitor's display (a module's price settings over PriceSettings::get()).
     *
     * For each setting, an own 0 (hide) or 1 (show) is used; anything else (no value, an empty value, which is how a
     * choice to inherit is stored) takes the inherited value.
     *
     * @param array $own The display's own choices, by setting; other keys are ignored.
     * @param array $base The display they inherit (a resolved one, every setting present).
     *
     * @return array Every setting of FIELDS, each 0 or 1.
     * @since  1.0.0
     */
    public static function merge(array $own, array $base): array
    {
        $merged = [];

        foreach (self::FIELDS as $field) {
            $value = (string) ($own[$field] ?? '');
            $merged[$field] = ($value === '0' || $value === '1') ? (int) $value : (int) ($base[$field] ?? 1);
        }

        return $merged;
    }

    // Utility methods

    /**
     * Create settings array with all elements hidden
     *
     * @return array Settings array with all values set to 0
     * @since  1.0.0
     */
    private static function hideAll(): array
    {
        $settings = [];
        foreach (self::FIELDS as $field) {
            $settings[$field] = 0;
        }
        return $settings;
    }

    /**
     * Get default settings (all visible)
     *
     * @return array Default settings array
     * @since  1.0.0
     */
    private static function defaults(): array
    {
        $settings = [];
        foreach (self::FIELDS as $field) {
            $settings[$field] = 1;
        }
        return $settings;
    }

    /**
     * Log error to Joomla logging system
     *
     * Errors are logged but never displayed to end users to ensure
     * graceful degradation.
     *
     * @param string $message Error description
     * @param Exception $exception Exception object
     *
     * @since  1.0.0
     */
    private static function log(string $message, Exception $exception): void
    {
        try {
            Log::add(
                $message . ': ' . ErrorText::of($exception),
                Log::WARNING,
                'com_alfa.prices',
            );
        } catch (Exception $e) {
            // Logging failed - continue silently
        }
    }
}
