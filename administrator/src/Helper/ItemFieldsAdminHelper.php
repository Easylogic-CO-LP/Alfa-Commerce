<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Catalog\RelatedLinksChangedEvent;
use Alfa\Component\Alfa\Administrator\Rule\DecimalRule;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartQuantityPolicy;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CommerceChange;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceRowPlaces;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedItems;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockVisibilityPolicy;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\BackorderPolicy;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryCommands;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryContext;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryProjectionMismatchException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryReservedFloorException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryTrackingException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitRetirementException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Alfa\Component\Alfa\Administrator\Service\Inventory\QuantityDecimal;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockHeldRefusedException;
use Alfa\Component\Alfa\Administrator\Service\ItemFields\ItemFieldDisplayResolver;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountUnits;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceFloor;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\Service\Pricing\StoredDecimal;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\Database\ParameterType;
use RuntimeException;
use Throwable;

/**
 * Admin-side helper for the per-item field layer.
 *
 * There is NO per-item wizard and NO flags: a field's role comes from where
 * the admin USES it in the "Fields & combinations" popup:
 *
 *   Variations    choice fields crossed by the explicit generator
 *                 (#__alfa_item_combinations + _values; depth-locked set)
 *   Options       cart-line modifiers with an optional price delta
 *                 (#__alfa_item_option_values; applied ON TOP of the final
 *                 price, never part of the price-row competition)
 *   Informational the item's descriptive values for specs/filters
 *                 (#__alfa_item_info_values)
 *
 * Eligibility = category scope of the published field definitions; display
 * order = definition ordering, everywhere. Pricing is NEVER value-level:
 * the single source of truth is #__alfa_items_prices (item rows and
 * per-combination rows), options being line modifiers on top.
 *
 * @since  2.0.0
 */
class ItemFieldsAdminHelper
{
    /**
     * The stored columns of a variant's price row that its editors render and
     * write, in one order: what the grid's price cell and the Edit window read,
     * and what the Edit window's rendered state is made of.
     *
     * @since  2.0.0
     */
    public const PRICE_ROW_COLUMNS = [
        'id', 'mode', 'operation', 'value', 'override_value', 'override_type',
        'currency_id', 'country_id', 'usergroup_id', 'user_id',
        'quantity_start', 'quantity_end', 'publish_up', 'publish_down', 'state',
    ];

    /**
     * Field roles in storefront render order: a field's place in the
     * variation -> option -> informational flow. The ShowOn forward-only guard
     * reads these: a rule may gate only on fields with a SMALLER role/rank
     * (shown before it) that are INTERACTIVE (a buyer actually chooses them);
     * informational values are static, never a switch. Mirrors the Site
     * ItemFieldsHelper so picker, badge and storefront agree.
     *
     * @since  2.0.0
     */
    public const ROLE_VARIATION = 0;
    public const ROLE_OPTION = 1;
    public const ROLE_INFORMATIONAL = 2;

    /**
     * Whether a field role is interactive (a buyer chooses it) and so may serve
     * as a ShowOn switch: variation or option, never informational.
     *
     * @param int $role A ROLE_* value.
     *
     *
     * @since  2.0.0
     */
    public static function isInteractiveRole(int $role): bool
    {
        return $role <= self::ROLE_OPTION;
    }

    /**
     * The item fields a combination may override: the CURATED set (a design
     * decision, deliberately not "everything"). Labels, descriptions, types,
     * options and multilingual-ness are NOT repeated anywhere: they derive
     * from each field's definition in forms/item.xml via
     * getCombinationOverrideDescriptors().
     *
     * @var string[]
     *
     * @since  2.0.0
     */
    public const COMBINATION_OVERRIDABLES = [
        'weight', 'width', 'height', 'depth',
        'quantity_min', 'quantity_max', 'quantity_step',
        'stock_action', 'stock_low', 'low_stock_notify', 'manage_stock',
        'backorder', 'min_qty', 'discount_rules',
        'name', 'short_desc', 'full_desc', 'stock_low_message', 'stock_zero_message',
    ];

    /**
     * How each SCALAR override is coerced on its way into
     * `#__alfa_item_combinations`: column => cast.
     *
     * THE registry, not a second list. saveSingleCombination() used to build a
     * hardcoded `$update` object maintained independently of
     * COMBINATION_OVERRIDABLES, so adding a field to the constant alone rendered
     * a control whose value the persist layer silently discarded: no error, no
     * log, the merchant simply typed into nothing. The two lists are now one:
     * a scalar with no entry here is not offered at all
     * ({@see self::getCombinationOverrideDescriptors()}), and everything offered
     * is written.
     *
     * Multilingual overridables are absent by design: their values live in the
     * sparse `#__alfa_item_combinations_<lang>` tables, written by
     * saveCombinationTranslations().
     *
     * @var array<string, string>
     *
     * @since  2.0.0
     */
    public const COMBINATION_OVERRIDE_CASTS = [
        'weight' => self::CAST_FLOAT,
        'width' => self::CAST_FLOAT,
        'height' => self::CAST_FLOAT,
        'depth' => self::CAST_FLOAT,
        'quantity_min' => self::CAST_QUANTITY_RULE,
        'quantity_max' => self::CAST_QUANTITY_RULE,
        'quantity_step' => self::CAST_QUANTITY_RULE,
        'stock_low' => self::CAST_FLOAT,
        'min_qty' => self::CAST_FLOAT,
        'low_stock_notify' => self::CAST_BOOL,
        'manage_stock' => self::CAST_BOOL,
        'stock_action' => self::CAST_ENUM_STOCK_ACTION,
        'backorder' => self::CAST_ENUM_BACKORDER,
        // The variant's own discount rules switch: blank follows the product.
        'discount_rules' => self::CAST_BOOL,
    ];

    /**
     * '' => null, anything else => float. `0` survives: an explicit zero is a
     * decision ("no safety stock here"), not an absent override.
     *
     * @since  2.0.0
     */
    public const CAST_FLOAT = 'float';

    /**
     * A quantity rule (minimum, maximum, step), an exact decimal: '' and an
     * exact zero store NULL, so the combination follows the product's rule;
     * any other value stores its exact canonical form. A posted rule is judged
     * before it is cast ({@see self::changedQuantityRules()}), so a value that
     * is not an exact quantity never reaches the column.
     *
     * @since  2.0.0
     */
    public const CAST_QUANTITY_RULE = 'quantity_rule';

    /**
     * The quantity rules a combination may override, in the order a refusal
     * names them.
     *
     * @var string[]
     *
     * @since  2.0.0
     */
    private const QUANTITY_RULE_COLUMNS = ['quantity_min', 'quantity_step', 'quantity_max'];

    /**
     * '' => null, '1' => 1, EVERYTHING ELSE => 0. Only ever for a two-valued
     * switch: routing a string enum through it stores every one of its values
     * as 0, which is exactly how `stock_action` overrides were destroyed.
     *
     * @since  2.0.0
     */
    public const CAST_BOOL = 'bool';

    /**
     * The four-valued visibility enum, including its "from configuration"
     * sentinel ({@see StockVisibilityPolicy::normaliseStoredValue()}).
     *
     * @since  2.0.0
     */
    public const CAST_ENUM_STOCK_ACTION = 'stock_action';

    /**
     * The backorder enum, whose empty string is a STORED decision ("follow the
     * shop") and whose "inherit" is a reserved token
     * ({@see BackorderPolicy::normaliseStoredValue()}).
     *
     * @since  2.0.0
     */
    public const CAST_ENUM_BACKORDER = 'backorder';

    /**
     * The overridables that describe a physical parcel. A VIRTUAL product has
     * none (nothing is boxed, weighed or shipped), so its combinations are not
     * offered these at all: a value typed there would be carried into shipping
     * quotes that never run.
     *
     * @var string[]
     *
     * @since  2.0.0
     */
    public const COMBINATION_DIMENSION_FIELDS = ['weight', 'width', 'height', 'depth'];

    /**
     * Request-scoped memo for {@see self::getFieldsPopupData()}: opening the
     * visibility popup renders the field AND its banner, each of which needs the
     * item's fields; without this they'd each run the same query set. Keyed by
     * item + category scope, so it is safe across callers in one request.
     *
     * @var array<string, array>
     *
     * @since  2.0.0
     */
    private static array $fieldsPopupCache = [];

    /**
     * What the stock-tracking switch of the last saveSingleCombination() call
     * did: the inventory service's changeTracking() result, or null when that
     * save changed no unit's tracking. Read through lastTrackingChange().
     *
     * @var array{operation_id: ?string, movements: int, kept_rows: int, kept_on_hand: float}|null
     *
     * @since  2.0.0
     */
    private static ?array $lastTrackingChange = null;

    /**
     * Describe every overridable field from its forms/item.xml definition:
     * translated label/description, type, multilingual flag and (for
     * list/radio fields) the actual options, so the combinations editor
     * renders exactly what the item form defines, never a hardcoded copy.
     *
     * Two things are decided HERE rather than in the layout, because both are
     * questions the popup's raw-HTML renderer cannot answer:
     *
     *  - a scalar with no {@see self::COMBINATION_OVERRIDE_CASTS} entry is
     *    dropped, so a control the persist layer would discard is never drawn;
     *  - a VIRTUAL product's combinations get no dimension controls. The item
     *    form expresses that with `showon="is_virtual:0"`, which the popup
     *    deliberately ignores (core showon.js crashes on missing targets), so
     *    the rule has to be applied to the descriptor list itself.
     *
     * A field's help is its `variant_description` where the item form gives one, else its `description`: where an
     * empty value, or a choice, means something else for a variant (the product's setting first, not the shop's), the
     * product's help would be untrue in the variant's window. The stock action's choice that follows the shop is named
     * as on the product form ({@see self::stockActionGlobalText()}).
     *
     * @param bool $virtual Whether the parent item needs no shipping.
     *
     * @return array<string, object> name => descriptor
     *
     * @since  2.0.0
     */
    public static function getCombinationOverrideDescriptors(bool $virtual = false): array
    {
        // Memoised per shape, not globally: the two answers differ.
        static $descriptors = [];

        $shape = $virtual ? 'virtual' : 'physical';

        if (isset($descriptors[$shape])) {
            return $descriptors[$shape];
        }

        $form = new Form('com_alfa.item.overridables');
        $form->loadFile(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/item.xml', false);

        $built = [];

        foreach (self::COMBINATION_OVERRIDABLES as $name) {
            $field = $form->getField($name);

            if (!$field) {
                continue;
            }

            if ($virtual && \in_array($name, self::COMBINATION_DIMENSION_FIELDS, true)) {
                continue;
            }

            $multilingual = (string) $field->getAttribute('multilingual_table', '') !== '';
            $cast = self::COMBINATION_OVERRIDE_CASTS[$name] ?? '';

            // No cast = no column write. Rendering it would produce a control the
            // merchant fills in and saveSingleCombination() throws away.
            if (!$multilingual && $cast === '') {
                continue;
            }

            $type = strtolower((string) $field->getAttribute('type', 'text'));
            $options = [];

            // The field's own options (list/radio) drive the override select.
            try {
                foreach ($field->options ?? [] as $option) {
                    $options[] = (object) ['value' => (string) $option->value, 'text' => (string) $option->text];
                }
            } catch (Throwable $e) {
                // Field type without options: fine.
            }

            if ($name === 'stock_action') {
                $global = self::stockActionGlobalText(options: $options);

                foreach ($options as $option) {
                    if ($global !== null && (int) $option->value === StockVisibilityPolicy::ACTION_INHERIT) {
                        $option->text = $global;
                    }
                }
            }

            $help = (string) $field->getAttribute('variant_description', '') ?: (string) $field->getAttribute('description', '');
            $built[$name] = (object) [
                'name' => $name,
                'label' => Text::_((string) $field->getAttribute('label', $name)),
                'description' => $help !== '' ? Text::_($help) : '',
                'type' => $type,
                'multilingual' => $multilingual,
                'cast' => $cast,
                // The smallest number the field takes, '' for none.
                'min' => (string) $field->getAttribute('min', ''),
                'options' => $options,
                // What the "inherit the item" option POSTS. Blank normally; a
                // reserved token when the field's own options already spend ''
                // on a meaning of their own.
                'inherit_value' => self::combinationInheritValue(cast: $cast, options: $options),
            ];
        }

        $descriptors[$shape] = $built;

        return $built;
    }

    /**
     * The words of the stock action's choice that follows the shop's setting ({@see StockVisibilityPolicy::ACTION_INHERIT},
     * -1), naming that setting as Joomla's own "Use Global (x)" does: the same on the product form and in a variant's
     * window, where the choice skips the product and follows the shop too.
     *
     * @param array<object{value: string, text: string}> $options The stock action's choices, their words translated or
     *                                                            their language keys.
     *
     * @return string|null The words, or null when no choice is the shop's setting.
     *
     * @since  3.0.0
     */
    public static function stockActionGlobalText(array $options): ?string
    {
        $global = (string) (new StockVisibilityPolicy())->globalAction();

        foreach ($options as $option) {
            if ((string) $option->value === $global) {
                return Text::sprintf('JGLOBAL_USE_GLOBAL_VALUE', Text::_((string) $option->text));
            }
        }

        return null;
    }

    /**
     * The tab of a variant's Edit window each overridable field is on; a scalar not named here is on the Stock tab, and
     * the name, above the tabs, is on none ('').
     *
     * @var array<string, string>
     *
     * @since  3.0.0
     */
    public const OWN_VALUE_TABS = [
        'name' => '',
        'short_desc' => 'combo-general',
        'full_desc' => 'combo-general',
        'stock_low_message' => 'combo-logistics',
        'stock_zero_message' => 'combo-logistics',
        'discount_rules' => 'combo-pricing',
    ];

    /**
     * What a variant holds of its own rather than as its product: the one count the variants table's tags and the
     * Edit window's tab badges are made from.
     *
     * Each overridable field the variant gives a value of its own is one entry, named with its field's label, and a
     * text is one entry per language it is written in (Name (English)). A quantity rule of exactly 0 follows the
     * product as a blank one does, so it is not its own. The price rows, the price adjustments and the images are
     * counted apart, each on its tab.
     *
     *   weight 2, width 2, height 2, depth 2   -> 4 fields on the Stock tab: Weight, Width, Height, Depth
     *   a name in English and in Greek         -> 2 fields above the tabs: Name (English), Name (Ελληνικά)
     *   2 price rows, 1 adjustment, 3 images   -> prices 2, adjusts 1, images 3; tabs: Prices 3, Images 3
     *
     * @param object $combination The variant as the editor reads it (getItemCombinations(), getCombination()).
     * @param array<string, object> $descriptors The overridable fields (getCombinationOverrideDescriptors()).
     *
     * @return array{fields: list<array{field: string, label: string, tab: string}>, prices: int, adjusts: int, images: int, tabs: array<string, int>}
     *
     * @since  3.0.0
     */
    public static function ownValues(object $combination, array $descriptors): array
    {
        $fields = [];
        $languageTitles = null;

        foreach ($descriptors as $name => $descriptor) {
            $tab = self::OWN_VALUE_TABS[$name] ?? 'combo-logistics';

            if (!$descriptor->multilingual) {
                $value = $combination->{$name} ?? null;
                $own = $value !== null && !(\in_array($name, ['quantity_min', 'quantity_max', 'quantity_step'], true)
                    && ($rule = QuantityDecimal::parse(value: $value)) !== null && QuantityDecimal::isZero(a: $rule));

                if ($own) {
                    $fields[] = ['field' => $name, 'label' => (string) $descriptor->label, 'tab' => $tab];
                }

                continue;
            }

            foreach ((array) ($combination->translations ?? []) as $key => $row) {
                if (trim(strip_tags((string) (((array) $row)[$name] ?? ''))) !== '') {
                    $languageTitles ??= self::languageTitles();
                    $fields[] = ['field' => $name, 'label' => $descriptor->label . ' (' . ($languageTitles[$key] ?? $key) . ')', 'tab' => $tab];
                }
            }
        }

        $rows = (array) ($combination->price_rows ?? []);
        $adjusts = \count(array_filter($rows, static fn ($row): bool => (((array) $row)['_mode'] ?? 'price') === 'adjust'));
        $prices = \count($rows) - $adjusts;
        $images = (int) ($combination->media_count ?? 0);
        $tabs = array_count_values(array_filter(array_column($fields, 'tab')));
        $tabs['combo-pricing'] = ($tabs['combo-pricing'] ?? 0) + $prices + $adjusts;
        $tabs['combo-media'] = $images;

        return ['fields' => $fields, 'prices' => $prices, 'adjusts' => $adjusts, 'images' => $images, 'tabs' => array_filter($tabs)];
    }

    /**
     * Each content language by its own name without its country, by its table key: en_gb => English, el_gr => Ελληνικά.
     *
     * @return array<string, string>
     *
     * @since  3.0.0
     */
    private static function languageTitles(): array
    {
        static $titles = null;

        if ($titles === null) {
            $titles = [];

            foreach (\Joomla\CMS\Language\LanguageHelper::getLanguages('lang_code') as $code => $language) {
                $titles[strtolower(str_replace('-', '_', (string) $code))] = (string) preg_replace('/\s*\(.*\)$/', '', (string) ($language->title_native ?? $code));
            }
        }

        return $titles;
    }

    /**
     * The value a combination's "inherit the item" option must post.
     *
     * Blank is the natural choice and stays the default. It is only wrong when
     * the field's own option list already contains `value=""` with a different
     * meaning (`backorder`'s first option is "Use shop-wide setting"), because
     * the editor prepends its inherit option to that same list and the merchant
     * (and the persist layer) then face two identical blanks meaning two
     * different things.
     *
     * A new enum whose options include '' MUST be given a token here, or its
     * inherit option silently collides again.
     *
     * @param string $cast The field's COMBINATION_OVERRIDE_CASTS entry.
     * @param object[] $options The field's own options.
     *
     * @return string Reserved token, or '' when blank is unambiguous.
     *
     * @since  2.0.0
     */
    protected static function combinationInheritValue(string $cast, array $options): string
    {
        foreach ($options as $option) {
            if ((string) $option->value !== '') {
                continue;
            }

            return match ($cast) {
                self::CAST_ENUM_BACKORDER => BackorderPolicy::INHERIT_TOKEN,
                default => '',
            };
        }

        return '';
    }

    /**
     * Coerce ONE submitted override into the value its column stores.
     *
     * The casts are deliberately not interchangeable: each empty means
     * something different per family, and the one time that was glossed over
     * ({@see self::CAST_BOOL} applied to an enum) every override of that field
     * was destroyed on the next save.
     *
     * @param string $cast A CAST_* constant.
     * @param mixed $value The submitted value.
     *
     * @return float|int|string|null The column value; null = no override.
     *
     * @throws InvalidArgumentException When a quantity rule is not an exact quantity
     *                                  (the save judges every posted rule first).
     *
     * @since  2.0.0
     */
    protected static function castCombinationOverride(string $cast, mixed $value): float|int|string|null
    {
        $raw = trim((string) ($value ?? ''));

        // "Inherit the item" is a reserved token, never a value: the editor cannot
        // post an empty string for it, because `backorder`'s own option list already
        // uses '' to mean "follow the shop". Handled here, once, for EVERY cast;
        // left to the individual casts, CAST_BOOL would silently store it as 0.
        if ($raw === BackorderPolicy::INHERIT_TOKEN) {
            return null;
        }

        return match ($cast) {
            self::CAST_FLOAT => ($raw === '') ? null : (float) $raw,
            self::CAST_QUANTITY_RULE => self::inheritableQuantityRule(value: $raw),
            self::CAST_BOOL => ($raw === '') ? null : (($raw === '1') ? 1 : 0),
            self::CAST_ENUM_STOCK_ACTION => StockVisibilityPolicy::normaliseStoredValue(value: $value),
            self::CAST_ENUM_BACKORDER => BackorderPolicy::normaliseStoredValue(value: $value),
            // Unreachable while the registry and this match are edited together;
            // storing nothing is the only safe answer if they ever drift.
            default => null,
        };
    }

    /**
     * Why a variant's own weight, size or stock figure cannot be stored, in the operator's words, by the rule the
     * product's own is judged by ({@see DecimalRule}); null when it can, when it is empty (the product's counts) and for
     * an override that is no such number. The cast alone would store 5 for a 5,25 typed with a comma.
     *
     * @param string $column The override.
     * @param mixed $value The submitted value.
     *
     * @since  3.0.0
     */
    public static function overrideRefusal(string $column, mixed $value): ?string
    {
        if ((self::COMBINATION_OVERRIDE_CASTS[$column] ?? '') !== self::CAST_FLOAT) {
            return null;
        }

        $typed = \is_string($value) ? trim($value) : $value;

        return $typed === BackorderPolicy::INHERIT_TOKEN
            ? null
            : DecimalRule::refusal(value: $typed, least: (string) (self::getCombinationOverrideDescriptors()[$column]->min ?? ''));
    }

    /**
     * A combination's quantity rule as it is stored: NULL when it follows the
     * product's rule (blank, or exactly zero, which every reader treats as not
     * overridden), otherwise its exact canonical form.
     *
     * @param mixed $value A posted or stored rule.
     *
     *
     * @throws InvalidArgumentException When the value is not an exact quantity.
     *
     * @since  2.0.0
     */
    private static function inheritableQuantityRule(mixed $value): ?string
    {
        $raw = trim((string) ($value ?? ''));

        if ($raw === '') {
            return null;
        }

        $rule = QuantityDecimal::canonical(value: $raw);

        return QuantityDecimal::isZero(a: $rule) ? null : $rule;
    }

    /**
     * The quantity rules a Studio save changes, judged before anything is written.
     *
     * Each posted rule is read as an exact decimal. A blank rule, or a minimum or
     * maximum of exactly zero, follows the product's rule; a rule the combination
     * stores as zero follows it too. A posted rule is changed when it differs
     * exactly from the stored one. When the save changes a rule (or posts one
     * that cannot be read), the combination's resolved rules (its own where it
     * has them, the product's otherwise) must hold: every posted rule a number
     * not below zero with at most 8 decimal places and 16 digits before the
     * point, a step above zero, a minimum not above the maximum, and at least one
     * quantity a cart line can hold. A set the save does not change is not
     * judged, so rules stored before this check never block another edit.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param object $stored The combination's stored row.
     * @param array $row jform[combinations][<id>] from the Studio.
     *
     * @return array<string, ?string> The changed rules: column => the value to
     *                                store, null when it follows the product.
     *
     * @throws RuntimeException With the translated refusal naming the combination.
     *
     * @since  2.0.0
     */
    private static function changedQuantityRules(int $itemId, int $combinationId, object $stored, array $row): array
    {
        $changed = [];
        $unreadable = [];

        foreach (self::QUANTITY_RULE_COLUMNS as $column) {
            if (!\array_key_exists($column, $row)) {
                continue;
            }

            $value = $row[$column];
            $blank = $value === null
                || (\is_string($value) && \in_array(trim($value), ['', BackorderPolicy::INHERIT_TOKEN], true));
            $posted = $blank ? null : QuantityDecimal::parse(value: $value);

            if (!$blank && ($posted === null || QuantityDecimal::isNegative(a: $posted))) {
                $unreadable[] = $column;

                continue;
            }

            // A zero step is not a way to follow the product: it is refused below.
            if ($posted !== null && $column !== 'quantity_step' && QuantityDecimal::isZero(a: $posted)) {
                $posted = null;
            }

            if ($posted !== self::inheritableQuantityRule(value: $stored->{$column} ?? null)) {
                $changed[$column] = $posted;
            }
        }

        if ($changed === [] && $unreadable === []) {
            return [];
        }

        $reason = null;

        if ($unreadable !== []) {
            $descriptors = self::getCombinationOverrideDescriptors();
            $reason = implode(' ', array_map(
                static fn (string $column): string => Text::sprintf(
                    'COM_ALFA_ITEM_QUANTITY_RULE_INVALID',
                    (string) ($descriptors[$column]->label ?? $column),
                ),
                $unreadable,
            ));
        } elseif (($changed['quantity_step'] ?? null) !== null && QuantityDecimal::isZero(a: $changed['quantity_step'])) {
            $reason = Text::_('COM_ALFA_ITEM_QUANTITY_STEP_ZERO');
        } else {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $item = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->qn(self::QUANTITY_RULE_COLUMNS))
                    ->from($db->qn('#__alfa_items'))
                    ->where($db->qn('id') . ' = ' . $itemId),
            )->loadObject();

            // The rules the combination sells under once saved: its own where it
            // has one, the product's otherwise.
            $resolved = [];

            foreach (self::QUANTITY_RULE_COLUMNS as $column) {
                $resolved[$column] = CartQuantityPolicy::ruleValue(
                    combination: \array_key_exists($column, $changed) ? $changed[$column] : ($stored->{$column} ?? null),
                    item: $item->{$column} ?? null,
                );
            }

            $limited = QuantityDecimal::compare(a: $resolved['quantity_max'], b: QuantityDecimal::ZERO) > 0;

            if ($limited && QuantityDecimal::compare(a: $resolved['quantity_min'], b: $resolved['quantity_max']) > 0) {
                $reason = Text::sprintf(
                    'COM_ALFA_ITEM_QUANTITY_MIN_ABOVE_MAX',
                    QuantityDecimal::display(a: $resolved['quantity_min']),
                    QuantityDecimal::display(a: $resolved['quantity_max']),
                );
            } elseif (CartQuantityPolicy::saleMinimum(
                min: $resolved['quantity_min'],
                step: $resolved['quantity_step'],
                max: $resolved['quantity_max'],
            ) === null) {
                $reason = Text::sprintf(
                    'COM_ALFA_ITEM_QUANTITY_RULES_UNORDERABLE',
                    QuantityDecimal::display(a: $resolved['quantity_min']),
                    QuantityDecimal::display(a: $resolved['quantity_step']),
                    $limited
                        ? QuantityDecimal::display(a: $resolved['quantity_max'])
                        : Text::_('COM_ALFA_ITEM_QUANTITY_NO_MAXIMUM'),
                );
            }
        }

        if ($reason === null) {
            return $changed;
        }

        throw new RuntimeException(message: Text::sprintf(
            'COM_ALFA_COMBI_QUANTITY_RULES_REFUSED',
            self::escapedText(text: InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId)),
            $reason,
        ));
    }

    /**
     * Whether a Studio save changes the combination's backorder action or its
     * safety stock: with its quantity rules, the overrides that decide which
     * quantities can be sold.
     *
     * @param object $stored The combination's stored row.
     * @param object $update The columns the save writes, already cast.
     *
     *
     * @since  2.0.0
     */
    private static function saleOverridesChanged(object $stored, object $update): bool
    {
        if (property_exists($update, 'backorder')
            && $update->backorder !== ($stored->backorder === null ? null : (string) $stored->backorder)
        ) {
            return true;
        }

        if (!property_exists($update, 'min_qty')) {
            return false;
        }

        $before = $stored->min_qty === null ? null : (float) $stored->min_qty;
        $after = $update->min_qty === null ? null : (float) $update->min_qty;

        if ($before === null || $after === null) {
            return $before !== $after;
        }

        return !InventoryAvailabilityService::quantitiesAgree(a: $before, b: $after);
    }

    /**
     * Load everything the "Fields & combinations" popup renders: the
     * item-category-scoped field definitions (current-language names), each
     * with its value pool, the item's informational values and option rows.
     *
     * @param int $itemId The item being edited (0 = new).
     * @param array $categoryIds The item's category ids (field scope).
     *
     * @return array Field descriptor objects.
     *
     * @since  2.0.0
     */
    public static function getFieldsPopupData(int $itemId, array $categoryIds): array
    {
        $cacheKey = $itemId . '|' . implode(',', array_unique(array_map('intval', $categoryIds)));

        if (isset(self::$fieldsPopupCache[$cacheKey])) {
            return self::$fieldsPopupCache[$cacheKey];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $categoryIds = self::expandWithAncestors(categoryIds: array_map('intval', $categoryIds));

        // Published fields, scoping respected: no scoping rows = global. The
        // per-item GROUP order (item_field_overrides.ordering, set by dragging the
        // option/info group headers) is folded into the SAME query via a LEFT JOIN
        // (no extra query) and drives the sort, falling back to the global field
        // ordering when the item never reordered its groups.
        $query = $db->getQuery(true)
            ->select('f.*')
            ->select('ovr.ordering AS item_ordering')
            ->from($db->qn('#__alfa_item_fields', 'f'))
            ->join(
                'LEFT',
                $db->qn('#__alfa_item_field_overrides', 'ovr')
                . ' ON ovr.field_id = f.id AND ovr.item_id = ' . (int) $itemId,
            )
            ->where('f.state = 1')
            ->order('COALESCE(ovr.ordering, f.ordering) ASC, f.ordering ASC, f.id ASC');

        $scope = 'NOT EXISTS (SELECT 1 FROM ' . $db->qn('#__alfa_item_field_categories', 'sc')
            . ' WHERE sc.item_field_id = f.id)';

        if ($categoryIds) {
            $scope .= ' OR EXISTS (SELECT 1 FROM ' . $db->qn('#__alfa_item_field_categories', 'sc2')
                . ' WHERE sc2.item_field_id = f.id AND sc2.category_id IN (' . implode(',', $categoryIds) . '))';
        }

        $query->where('(' . $scope . ')');

        $db->setQuery($query);
        $fields = $db->loadObjectList('id') ?: [];

        // Everything this item has already committed to: a dimension of a saved
        // combination, an offered option, a printed spec. Unpublishing a field or
        // re-scoping it away from these categories must NOT blank rows that are
        // already saved: the query above drops such a field and the tab then
        // claims "no item fields" above six live combinations. They are loaded
        // here regardless of state and scope and flagged `retired`, which is what
        // keeps the generator and the value pickers from offering them again.
        $usedValueIds = self::usedValueIds($itemId);
        $retiredIds = $usedValueIds ? array_diff(self::fieldIdsOfValues($usedValueIds), array_keys($fields)) : [];

        if ($retiredIds) {
            $db->setQuery(
                $db->getQuery(true)
                    ->select('f.*')
                    ->select('ovr.ordering AS item_ordering')
                    ->from($db->qn('#__alfa_item_fields', 'f'))
                    ->join(
                        'LEFT',
                        $db->qn('#__alfa_item_field_overrides', 'ovr')
                        . ' ON ovr.field_id = f.id AND ovr.item_id = ' . (int) $itemId,
                    )
                    ->whereIn($db->qn('f.id'), array_map('intval', $retiredIds))
                    ->order('COALESCE(ovr.ordering, f.ordering) ASC, f.ordering ASC, f.id ASC'),
            );

            foreach ($db->loadObjectList('id') ?: [] as $id => $field) {
                $field->retired = true;
                $fields[$id] = $field;
            }
        }

        if (!$fields) {
            return self::$fieldsPopupCache[$cacheKey] = [];
        }

        $fieldIds = array_map('intval', array_keys($fields));

        foreach ($fields as $field) {
            $field->retired = !empty($field->retired);
            $field->display_name = '#' . (int) $field->id;
            $field->params_decoded = is_string($field->params) ? (json_decode($field->params, true) ?: []) : [];
            $field->values = [];
            $field->selected_value_ids = [];
            $field->option_rows = [];
        }

        // Field display names from the one resolver the storefront and the
        // order snapshot also read.
        foreach (ItemFieldDisplayResolver::fieldLabelMaps($fieldIds) as $id => $map) {
            $resolved = MultilingualHelper::resolveLangMap($map);

            if ($resolved !== '' && isset($fields[$id])) {
                $fields[$id]->display_name = $resolved;
            }
        }

        // Value pools.
        $db->setQuery(
            $db->getQuery(true)
                ->select('v.id, v.item_field_id, v.params, v.state')
                ->from($db->qn('#__alfa_item_field_values', 'v'))
                ->whereIn($db->qn('v.item_field_id'), $fieldIds)
                ->where(
                    $usedValueIds
                        ? '(v.state = 1 OR v.id IN (' . implode(',', $usedValueIds) . '))'
                        : 'v.state = 1',
                )
                ->order('v.ordering ASC, v.id ASC'),
        );
        $values = $db->loadObjectList('id') ?: [];

        foreach ($values as $value) {
            $value->display_name = '#' . $value->id;
            $value->in_use = in_array((int) $value->id, $usedValueIds, true);
            $value->retired = (int) $value->state !== 1;
        }

        if ($values) {
            foreach (ItemFieldDisplayResolver::valueTextMaps(array_map('intval', array_keys($values))) as $id => $map) {
                $resolved = MultilingualHelper::resolveLangMap($map);

                if ($resolved !== '' && isset($values[$id])) {
                    $values[$id]->display_name = $resolved;
                }
            }
        }

        foreach ($values as $value) {
            $field = $fields[(int) $value->item_field_id];

            // A retired field keeps exactly the values its rows depend on: enough
            // to render what is saved, never enough to build something new.
            if ($field->retired && !$value->in_use) {
                continue;
            }

            $field->values[] = $value;
        }

        if ($itemId > 0) {
            // Informational values of this item, in per-item drag order.
            $db->setQuery(
                $db->getQuery(true)
                    ->select('value_id')
                    ->from($db->qn('#__alfa_item_info_values'))
                    ->where($db->qn('item_id') . ' = ' . $itemId)
                    ->order($db->qn('ordering') . ' ASC, ' . $db->qn('value_id') . ' ASC'),
            );
            $selected = array_map('intval', $db->loadColumn() ?: []);

            foreach ($selected as $valueId) {
                if (isset($values[$valueId])) {
                    $fields[(int) $values[$valueId]->item_field_id]->selected_value_ids[] = $valueId;
                }
            }

            // Option rows of this item (offered value + optional price delta).
            // The row id is the 'option' scope id for field plugin config.
            $db->setQuery(
                $db->getQuery(true)
                    ->select($db->qn(['id', 'value_id', 'operation', 'amount', 'apply_on']))
                    ->from($db->qn('#__alfa_item_option_values'))
                    ->where($db->qn('item_id') . ' = ' . $itemId)
                    ->order($db->qn('ordering') . ' ASC, ' . $db->qn('id') . ' ASC'),
            );

            foreach ($db->loadObjectList() ?: [] as $optionRow) {
                $valueId = (int) $optionRow->value_id;

                if (isset($values[$valueId])) {
                    $fields[(int) $values[$valueId]->item_field_id]->option_rows[$valueId] = $optionRow;
                }
            }
        }

        return self::$fieldsPopupCache[$cacheKey] = array_values($fields);
    }

    /**
     * Value ids this item has already committed to: every dimension of a saved
     * combination, every offered option row and every printed spec.
     *
     * These are the rows a merchant can see on the item, so they must keep
     * rendering after the field or the value behind them is unpublished or
     * re-scoped. Anything reached only through this list is `retired`: shown,
     * never offered.
     *
     * @param int $itemId The item being edited (0 = new, nothing committed).
     *
     * @return int[] Unique value ids, unordered.
     *
     * @since   2.0.0
     */
    private static function usedValueIds(int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery(
            'SELECT cv.' . $db->qn('value_id') . ' FROM ' . $db->qn('#__alfa_item_combination_values', 'cv')
            . ' INNER JOIN ' . $db->qn('#__alfa_item_combinations', 'c')
            . ' ON c.id = cv.combination_id AND c.item_id = ' . $itemId
            . ' UNION SELECT ' . $db->qn('value_id') . ' FROM ' . $db->qn('#__alfa_item_info_values')
            . ' WHERE ' . $db->qn('item_id') . ' = ' . $itemId
            . ' UNION SELECT ' . $db->qn('value_id') . ' FROM ' . $db->qn('#__alfa_item_option_values')
            . ' WHERE ' . $db->qn('item_id') . ' = ' . $itemId,
        );

        return array_map('intval', $db->loadColumn() ?: []);
    }

    /**
     * The fields the given values belong to.
     *
     * @param int[] $valueIds Value ids.
     *
     * @return int[] Field ids, unique, unordered.
     *
     * @since   2.0.0
     */
    private static function fieldIdsOfValues(array $valueIds): array
    {
        if (!$valueIds) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->select('DISTINCT ' . $db->qn('item_field_id'))
                ->from($db->qn('#__alfa_item_field_values'))
                ->whereIn($db->qn('id'), array_map('intval', $valueIds)),
        );

        return array_map('intval', $db->loadColumn() ?: []);
    }

    /**
     * Expand category ids with all their ancestors (a field scoped to
     * "Clothing" applies to items in "Clothing > Shirts"). Admin-side walk
     * over parent_id; CategoryHelper::getDescendantIds is Site-only.
     *
     * @param array $categoryIds The item's category ids.
     *
     * @return array Unique ids including every ancestor.
     *
     * @since  2.0.0
     */
    protected static function expandWithAncestors(array $categoryIds): array
    {
        $categoryIds = array_values(array_filter(array_map('intval', $categoryIds)));

        if (!$categoryIds) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->select($db->qn(['id', 'parent_id']))
                ->from($db->qn('#__alfa_categories')),
        );
        // Whole rows by id: a column asked of loadAssocList() answers the whole row when the
        // column is NULL, and a NULL parent is a category with no parent.
        $parents = $db->loadAssocList(key: 'id') ?: [];

        $expanded = [];

        foreach ($categoryIds as $categoryId) {
            $guard = 0;

            while ($categoryId > 0 && !isset($expanded[$categoryId]) && $guard++ < 100) {
                $expanded[$categoryId] = true;
                $categoryId = (int) ($parents[$categoryId]['parent_id'] ?? 0);
            }
        }

        return array_map('intval', array_keys($expanded));
    }

    /**
     * The variants grid's Generate, whole, as its panel and the REST API's generate route ask it: the product marked
     * for its catalogue rebuild first and rebuilt after the rows, so none of its new variants is ever left unbuilt; the
     * missing combinations of the values picked created ({@see self::generateCombinations()}); and, while the product
     * had no variant yet, the order the fields were given in kept as its variant columns' order
     * ({@see self::applyGeneratorFieldOrder()}), said back even when no row was created (a pure reorder).
     *
     * @param int $itemId The item id.
     * @param array $valuesByField [field_id => [value_id, ...]], in the order of the panel's fields.
     *
     * @return array{created: int, reordered: bool}
     *
     * @throws RefusedException When generation is refused (409), in words the merchant reads.
     * @throws StockHeldRefusedException When the product's own stock still holds.
     * @throws FailedException When the combinations were made and the order of their fields was not stored.
     *
     * @since  3.0.0
     */
    public static function generateFromPanel(int $itemId, array $valuesByField): array
    {
        $wasFresh = self::getCombinationFieldIds(itemId: $itemId) === [];
        $change = ProjectionManager::markChange(itemId: $itemId);

        try {
            $created = self::generateCombinations(itemId: $itemId, valuesByField: $valuesByField);

            try {
                $reordered = $wasFresh && self::applyGeneratorFieldOrder(itemId: $itemId, orderedVariantIds: array_keys($valuesByField));
            } catch (Throwable $e) {
                // The combinations are in the list by now, so no answer may say that nothing was saved.
                Log::add(entry: 'Product #' . $itemId . ': its combinations were made, the order of their fields was not stored: ' . $e::class . ': ' . ErrorText::of($e), priority: Log::ERROR, category: 'com_alfa.items');

                throw new FailedException(sentence: Text::_('COM_ALFA_API_NOT_FINISHED'), previous: $e);
            }
        } finally {
            ProjectionManager::rebuildChanged(change: $change);
        }

        return ['created' => $created, 'reordered' => $reordered];
    }

    /**
     * Generate combinations EXPLICITLY from a chosen subset of values:
     * the admin picks which values per variant field to
     * cross, presses Generate, and ONLY the missing tuples are created:
     * additive and idempotent, so repeated generation never duplicates and
     * nothing is ever auto-deleted or auto-unpublished. Combinations exist
     * only because the admin asked for them; unwanted ones are deleted from
     * the grid. The payload is validated against the item's variant fields
     * and OFFERED values; unknown ids are silently dropped.
     *
     * Rows are matched by signature (sorted value ids joined by '-') against
     * the item's current combinations; archived ones are not part of the
     * catalogue. Exactly one published combination ends up default_on.
     *
     * Creating combinations moves the product's sellable stock onto them, so a
     * generation that creates anything runs in one transaction that first locks
     * the product's stock records and refuses while the product itself still
     * holds stock (on hand or reserved at any location, an open reservation, a
     * pending stock effect), while an open order line sold on the product
     * itself still has stock to deduct from it, or while its stock figures
     * disagree with its stock records. The refusal names each such order line.
     * Nothing is written off or moved: the operator resolves the
     * product's own stock first. New combination rows carry no stock figures;
     * their stock exists only once the inventory service records some.
     *
     * A wanted signature that an archived combination of the item still
     * carries (a combination deleted while order history named it) brings that
     * same row back: the inventory service publishes it again with its stock
     * records, and its value links and position are written as for a new row.
     * A second row with the same signature is never created.
     *
     * An archived product is kept only for its order history and is refused
     * before any work. The product's state is read again with a lock as the
     * last statement before the commit, so an archive that commits while the
     * generation runs is always seen and the whole generation rolls back.
     *
     * @param int $itemId The item id.
     * @param array $valuesByField [field_id => [value_id, ...]] chosen in the generator panel.
     *
     * @return int Number of combinations created or brought back from the archive.
     *
     * @throws RefusedException When generation is refused (409), in words the merchant reads.
     * @throws StockHeldRefusedException When the product's own stock still holds.
     *
     * @since  2.0.0
     */
    public static function generateCombinations(int $itemId, array $valuesByField): int
    {
        if ($itemId <= 0 || !$valuesByField) {
            return 0;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        // An archived product is kept only for its order history: it takes no new
        // combination, and none of its archived combinations comes back.
        if (!CombinationState::isCurrent(state: self::itemState(itemId: $itemId, lock: false))) {
            throw RefusedException::conflict(code: 'item_archived', sentence: Text::_('COM_ALFA_COMBI_GENERATE_ITEM_ARCHIVED'));
        }

        // Eligible dimensions: published, NON-informational fields scoped to
        // the item's categories; no assignment step exists: a field is a
        // variant dimension BECAUSE combinations use it.
        // The payload decides which fields participate, so a Size-only
        // generation is legitimate.
        $eligibleFieldIds = self::getEligibleChoiceFieldIds(itemId: $itemId);

        // Honour the payload's field order (the generator popup lets the admin drag
        // whole fields to set the DIMENSION order) while still restricting to the
        // item's eligible variant fields. array_intersect keeps the FIRST array's
        // order, so the payload (DOM) order leads, not the default field ordering.
        $participating = array_values(array_intersect(
            array_map('intval', array_keys($valuesByField)),
            $eligibleFieldIds,
        ));

        $existing = self::loadCombinationRows(itemId: $itemId);

        if (!$participating) {
            return 0;
        }

        // A field already serving as an OPTION cannot also be a dimension.
        $db->setQuery(
            $db->getQuery(true)
                ->select('DISTINCT v.item_field_id')
                ->from($db->qn('#__alfa_item_option_values', 'ov'))
                ->join('INNER', $db->qn('#__alfa_item_field_values', 'v') . ' ON v.id = ov.value_id')
                ->where('ov.item_id = ' . $itemId),
        );
        $optionFieldIds = array_map('intval', $db->loadColumn() ?: []);

        if (array_intersect($participating, $optionFieldIds)) {
            throw RefusedException::conflict(code: 'field_is_option', sentence: Text::_('COM_ALFA_COMBI_FIELD_IS_OPTION'));
        }

        // DEPTH LOCK: every combination of an item lives on the SAME
        // dimension set. With existing combinations the chosen field set must
        // match it EXACTLY (no Size-only rows next to Size*Color rows); to
        // change dimensions, delete all combinations and generate afresh.
        if ($existing) {
            $existingFieldIds = self::getCombinationFieldIds(itemId: $itemId);
            $chosenFieldIds = $participating;
            sort($existingFieldIds);
            sort($chosenFieldIds);

            if ($existingFieldIds && $chosenFieldIds !== $existingFieldIds) {
                throw RefusedException::conflict(code: 'other_fields', sentence: Text::_('COM_ALFA_COMBI_GENERATE_DEPTH_LOCK'));
            }
        }

        // The full published POOL of each variant field; for variant fields
        // the combinations themselves are the source of truth for what is
        // sellable, so generation picks from the whole
        // pool, not a per-item "offered" subset.
        $db->setQuery(
            $db->getQuery(true)
                ->select('v.id, v.item_field_id')
                ->from($db->qn('#__alfa_item_field_values', 'v'))
                ->whereIn($db->qn('v.item_field_id'), $participating)
                ->where('v.state = 1')
                ->order('v.ordering ASC'),
        );
        $pool = $db->loadObjectList() ?: [];

        $poolPerField = array_fill_keys($participating, []);

        foreach ($pool as $value) {
            $poolPerField[(int) $value->item_field_id][] = (int) $value->id;
        }

        // The chosen subset, validated: only variant fields, only published
        // pool values. Every variant field needs at least one chosen value or
        // the cross-product is meaningless; abort quietly.
        $perField = [];

        foreach ($poolPerField as $fieldId => $poolIds) {
            $chosen = array_map('intval', (array) ($valuesByField[$fieldId] ?? []));
            $perField[$fieldId] = array_values(array_intersect($chosen, $poolIds));

            if (!$perField[$fieldId]) {
                return 0;
            }
        }

        // Cross-product.
        $tuples = [[]];

        foreach ($perField as $valueIds) {
            $next = [];

            foreach ($tuples as $tuple) {
                foreach ($valueIds as $valueId) {
                    $next[] = array_merge($tuple, [$valueId]);
                }
            }

            $tuples = $next;
        }

        $wantedSignatures = [];

        foreach ($tuples as $tuple) {
            $sorted = $tuple;
            sort($sorted);
            $wantedSignatures[implode('-', $sorted)] = $tuple;
        }

        // Inserts: signatures without a row yet (existing ones are untouched
        // - additive generation has no orphan concept).
        $existingBySignature = [];

        foreach ($existing as $combination) {
            $existingBySignature[$combination->signature] = $combination;
        }

        $missing = array_diff_key($wantedSignatures, $existingBySignature);

        if ($missing === []) {
            self::ensureOnePublishedDefault(itemId: $itemId);

            return 0;
        }

        $inventory = new InventoryService();
        $created = 0;

        $db->transactionStart(true);

        try {
            // The product's stock records are locked first (the inventory lock
            // order), so no stock can land on the product itself between the
            // check and the inserts.
            $inventory->lockItemStock(itemId: $itemId);
            $inventory->assertUnitsClear(itemId: $itemId, combinationIds: [0]);
            $inventory->assertProjectionsAgree(itemId: $itemId);

            // Wanted signatures an archived combination of the item still
            // carries: the inventory service brings those rows back (published,
            // with their stock records) instead of a duplicate signature.
            $archived = array_intersect_key(self::loadArchivedBySignature(itemId: $itemId), $missing);

            if ($archived !== []) {
                $inventory->reactivateUnits(
                    itemId: $itemId,
                    combinationIds: array_map(static fn (object $row): int => (int) $row->id, array_values($archived)),
                    context: InventoryContext::ambient(),
                );
            }

            $ordering = count($existing);
            $userId = (int) Factory::getApplication()->getIdentity()?->id;

            foreach ($missing as $signature => $tuple) {
                if (isset($archived[$signature])) {
                    $combinationId = (int) $archived[$signature]->id;

                    // updateObject() takes the row by reference, so it is held in a variable.
                    $reactivated = (object) [
                        'id' => $combinationId,
                        'ordering' => $ordering++,
                        'modified_by' => $userId,
                    ];

                    $db->updateObject(table: '#__alfa_item_combinations', object: $reactivated, key: 'id');

                    // Links are written afresh from the tuple, as for a new row.
                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->qn('#__alfa_item_combination_values'))
                            ->where($db->qn('combination_id') . ' = ' . $combinationId),
                    );
                    $db->execute();
                } else {
                    // A new variant follows the product in everything it may hold of its own: each override written
                    // NULL in the statement itself. insertObject() leaves a null out, and the column's default then
                    // decides, which on a shop installed before 2.0.0 was 0: a weight of 0 in place of the product's.
                    $overrides = array_keys(self::COMBINATION_OVERRIDE_CASTS);
                    $db->setQuery(
                        $db->getQuery(true)
                            ->insert($db->qn('#__alfa_item_combinations'))
                            ->columns($db->qn(['item_id', 'signature', 'sku', 'gtin', 'mpn', 'default_on', 'state', 'ordering', 'created_by', 'modified_by', ...$overrides]))
                            ->values(implode(', ', [
                                $itemId, $db->q($signature), $db->q(''), $db->q(''), $db->q(''), 0, 1, $ordering++, $userId, 0,
                                ...array_fill(0, \count($overrides), 'NULL'),
                            ])),
                    )->execute();
                    $combinationId = (int) $db->insertid();
                }

                foreach ($tuple as $valueId) {
                    $linkRow = (object) [
                        'combination_id' => $combinationId,
                        'value_id' => (int) $valueId,
                    ];
                    $db->insertObject('#__alfa_item_combination_values', $linkRow);
                }

                $created++;
            }

            self::ensureOnePublishedDefault(itemId: $itemId);

            // The last read before the commit, with a lock: an archive of the
            // product that committed while this generation ran is seen here, and
            // the generation is undone whole.
            if (!CombinationState::isCurrent(state: self::itemState(itemId: $itemId, lock: true))) {
                throw RefusedException::conflict(code: 'item_archived', sentence: Text::_('COM_ALFA_COMBI_GENERATE_ITEM_ARCHIVED'));
            }

            TransactionState::commitLevel(db: $db);
        } catch (InventoryUnitRetirementException $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            // The refusal in both forms: plain for an API answer, markup with its order lines linked for the
            // generator's dialog.
            throw new StockHeldRefusedException(
                self::stockHeldText(itemId: $itemId, key: 'COM_ALFA_COMBI_GENERATE_PARENT_STOCK', blockers: $e->blockers, markup: false),
                self::stockHeldText(itemId: $itemId, key: 'COM_ALFA_COMBI_GENERATE_PARENT_STOCK', blockers: $e->blockers, markup: true),
                $e,
            );
        } catch (InventoryProjectionMismatchException $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw RefusedException::conflict(code: 'figures_disagree', sentence: Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE'));
        } catch (InventoryUnitException $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            // The product was archived before its archived combinations could come back.
            if ($e->reason === InventoryUnitException::ITEM_ARCHIVED) {
                throw RefusedException::conflict(code: 'item_archived', sentence: Text::_('COM_ALFA_COMBI_GENERATE_ITEM_ARCHIVED'));
            }

            throw $e;
        } catch (Throwable $e) {
            // After a deadlock the whole transaction is gone, on the server and
            // in the driver's count.
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        return $created;
    }

    /**
     * Leave exactly one published combination of the item marked default_on:
     * the current one when there is exactly one, otherwise the first published
     * combination in the variant order (ordering, then id), so combinations
     * that share a position never leave the choice to the database.
     *
     * @param int $itemId The item id.
     *
     *
     * @since  2.0.0
     */
    public static function ensureOnePublishedDefault(int $itemId): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery(
            $db->getQuery(true)
                ->select($db->qn('id'))
                ->from($db->qn('#__alfa_item_combinations'))
                ->where($db->qn('item_id') . ' = ' . $itemId)
                ->where($db->qn('state') . ' = 1')
                ->where($db->qn('default_on') . ' = 1')
                ->order($db->qn('ordering') . ' ASC, ' . $db->qn('id') . ' ASC'),
        );
        $defaults = array_map('intval', $db->loadColumn() ?: []);

        if (count($defaults) !== 1) {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->qn('#__alfa_item_combinations'))
                    ->set($db->qn('default_on') . ' = 0')
                    ->where($db->qn('item_id') . ' = ' . $itemId),
            );
            $db->execute();

            $db->setQuery(
                $db->getQuery(true)
                    ->select($db->qn('id'))
                    ->from($db->qn('#__alfa_item_combinations'))
                    ->where($db->qn('item_id') . ' = ' . $itemId)
                    ->where($db->qn('state') . ' = 1')
                    ->order($db->qn('ordering') . ' ASC, ' . $db->qn('id') . ' ASC')
                    ->setLimit(1),
            );
            $firstId = (int) $db->loadResult();

            if ($firstId > 0) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->update($db->qn('#__alfa_item_combinations'))
                        ->set($db->qn('default_on') . ' = 1')
                        ->where($db->qn('id') . ' = ' . $firstId),
                );
                $db->execute();
            }
        }
    }

    /**
     * The item's archived combinations by signature: rows kept only as the
     * stock identity of order history, which generation brings back when the
     * same signature is wanted again.
     *
     * @param int $itemId The item id.
     *
     * @return array<string, object> signature => row {id, signature}.
     *
     * @since  2.0.0
     */
    private static function loadArchivedBySignature(int $itemId): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->select($db->qn(['id', 'signature']))
                ->from($db->qn('#__alfa_item_combinations'))
                ->where($db->qn('item_id') . ' = ' . $itemId)
                ->where($db->qn('state') . ' = ' . CombinationState::ARCHIVED),
        );

        $bySignature = [];

        foreach ($db->loadObjectList() ?: [] as $row) {
            $bySignature[(string) $row->signature] = $row;
        }

        return $bySignature;
    }

    /**
     * A product's catalogue state. The locking read, taken inside a transaction,
     * waits for a concurrent change of the product row to commit and reads what
     * it committed.
     *
     * @param int $itemId The product.
     * @param bool $lock Read with a lock (inside a transaction).
     *
     * @return int|null Null when the product has no row.
     *
     * @since  2.0.0
     */
    private static function itemState(int $itemId, bool $lock): ?int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $state = $db->setQuery(
            'SELECT ' . $db->qn('state')
            . ' FROM ' . $db->qn('#__alfa_items')
            . ' WHERE ' . $db->qn('id') . ' = ' . $itemId
            . ($lock ? ' FOR UPDATE' : ''),
        )->loadResult();

        return $state === null ? null : (int) $state;
    }

    /**
     * The item's category ids (raw assignment, no ancestor expansion).
     *
     * @param int $itemId The item id.
     *
     * @return int[]
     *
     * @since  2.0.0
     */
    public static function getItemCategoryIds(int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->select($db->qn('category_id'))
                ->from($db->qn('#__alfa_items_categories'))
                ->where($db->qn('item_id') . ' = ' . $itemId),
        );

        return array_map('intval', $db->loadColumn() ?: []);
    }

    /**
     * Published, NON-informational fields scoped to the item's categories:
     * the candidate dimensions/options of this item. Every field is uniform
     * (each has at least one value), so eligibility is the category scope
     * alone; no field-type taxonomy.
     *
     * @param int $itemId The item id.
     *
     * @return int[] Field ids in definition order.
     *
     * @since  2.0.0
     */
    public static function getEligibleChoiceFieldIds(int $itemId): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $categoryIds = self::expandWithAncestors(
            categoryIds: self::getItemCategoryIds(itemId: $itemId),
        );

        $query = $db->getQuery(true)
            ->select($db->qn('f.id'))
            ->from($db->qn('#__alfa_item_fields', 'f'))
            ->where('f.state = 1')
            ->where('f.informational = 0')
            ->order('f.ordering ASC');

        $scope = 'NOT EXISTS (SELECT 1 FROM ' . $db->qn('#__alfa_item_field_categories', 'sc')
            . ' WHERE sc.item_field_id = f.id)';

        if ($categoryIds) {
            $scope .= ' OR EXISTS (SELECT 1 FROM ' . $db->qn('#__alfa_item_field_categories', 'sc2')
                . ' WHERE sc2.item_field_id = f.id AND sc2.category_id IN (' . implode(',', $categoryIds) . '))';
        }

        $query->where('(' . $scope . ')');
        $db->setQuery($query);

        $ids = array_map('intval', $db->loadColumn() ?: []);

        return $ids;
    }

    /**
     * Persist a field's per-item ShowOn (visibility) rule, MERGED into its existing
     * item-scoped config so a plugin's own keys (e.g. the configurator's areas)
     * survive. An empty / cleared rule drops the key; the field then falls back to
     * its global field-scoped rule, or to always-visible. The frontend reads the
     * merged effective rule via {@see \Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper}.
     *
     * @param int $itemId The owning item id.
     * @param int $fieldId The item-field id.
     * @param string $rule The builder's canonical rule JSON ('' clears it).
     *
     * @return bool True on success.
     *
     * @since  2.0.0
     */
    public static function saveItemShowon(int $itemId, int $fieldId, string $rule): bool
    {
        if ($itemId <= 0 || $fieldId <= 0) {
            return false;
        }

        $config = FieldParams::read(scope: FieldParams::SCOPE_ITEM, scopeId: $itemId, fieldId: $fieldId)->toArray();
        $rule = trim($rule);

        if ($rule === '' || $rule === '{}' || $rule === 'null') {
            unset($config['showon']);
        } else {
            $config['showon'] = $rule;
        }

        return FieldParams::write(
            scope: FieldParams::SCOPE_ITEM,
            scopeId: $itemId,
            fieldId: $fieldId,
            itemId: $itemId,
            config: $config,
        );
    }

    /**
     * Save a field's visibility rule for one product, as the field's Visibility popup saves it and the REST API's
     * visibility route saves it ({@see self::saveItemShowon()}), and answer the field's visibility as the product now
     * shows it ({@see self::visibilityOf()}).
     *
     * @param int $itemId The product.
     * @param int $fieldId The item field.
     * @param string $rule The builder's canonical rule JSON ('' clears it).
     *
     * @return array{saved: bool, state: string, summary: string}
     *
     * @since  3.0.0
     */
    public static function saveVisibility(int $itemId, int $fieldId, string $rule): array
    {
        $saved = self::saveItemShowon(itemId: $itemId, fieldId: $fieldId, rule: $rule);

        return ['saved' => $saved] + self::visibilityOf(itemId: $itemId, fieldId: $fieldId);
    }

    /**
     * A field's visibility on one product, as the product's field shows it ({@see self::getShowonDisplay()}): its
     * state (set, inherited, none, invalid) and the rule's summary in words.
     *
     * @param int $itemId The product.
     * @param int $fieldId The item field.
     *
     * @return array{state: string, summary: string}
     *
     * @since  3.0.0
     */
    public static function visibilityOf(int $itemId, int $fieldId): array
    {
        $fields = self::getFieldsPopupData(itemId: $itemId, categoryIds: self::getItemCategoryIds(itemId: $itemId));
        $display = self::getShowonDisplay(itemId: $itemId, fields: $fields)[$fieldId] ?? ['state' => 'none', 'summary' => ''];

        return ['state' => (string) $display['state'], 'summary' => (string) $display['summary']];
    }

    /**
     * Assemble the visibility popup's data for ONE field: the field row (used to
     * scope the builder's operands + exclude self) and its stored item-scoped rule.
     * Mirrors {@see self::getFieldsPopupData}; the controller stays thin.
     *
     * @param int $itemId The owning item id.
     * @param int $fieldId The item-field id whose visibility is being edited.
     *
     * @return array|null ['field' => object, 'itemId' => int, 'rule' => string], or null when absent.
     *
     * @since  2.0.0
     */
    public static function getShowonPopupData(int $itemId, int $fieldId): ?array
    {
        $allFields = self::getFieldsPopupData(itemId: $itemId, categoryIds: self::getItemCategoryIds(itemId: $itemId));
        $field = null;

        foreach ($allFields as $candidate) {
            if ((int) $candidate->id === $fieldId) {
                $field = $candidate;

                break;
            }
        }

        if ($field === null) {
            return null;
        }

        $itemRule = (string) FieldParams::read(scope: FieldParams::SCOPE_ITEM, scopeId: $itemId, fieldId: $fieldId)->get('showon', '');
        $globalRule = (string) ($field->params_decoded['showon'] ?? '');
        $isRule = static fn (string $rule): bool => $rule !== '' && $rule !== '{}' && $rule !== 'null' && $rule !== '[]';

        return [
            'field' => $field,
            'itemId' => $itemId,
            'rule' => $itemRule,
            // The global field-definition rule, summarised server-side (read-only on
            // top of the popup). 'overrides' = an item rule is also set, so the label
            // reads "Overrides" rather than "Inherits".
            'inheritedSummary' => $isRule($globalRule) ? ShowonSummary::forItemFields(rule: $globalRule, fields: $allFields) : '',
            'overrides' => $isRule($itemRule) && $isRule($globalRule),
        ];
    }

    /**
     * Per-field GLOBAL (field-definition) ShowOn summaries for the item-fields list,
     * in one batched value-label query. Only fields that carry a rule appear in the
     * result. Operand labels come from the page's own fields (an off-page operand
     * falls back to its number).
     *
     * @param object[] $fields The list rows (carry ->id, ->name, ->params).
     *
     * @return array<int, string> field id => human summary.
     *
     * @since  2.0.0
     */
    public static function getGlobalShowonSummaries(array $fields): array
    {
        // Item-field rules compare value-pool ids; gather every id referenced and
        // load its label, then hand the shared renderer the id -> label map. (Form
        // fields enter values by hand and pass none; ShowonSummary::globalSummaries
        // then prints them as-is.)
        $valueIds = [];

        foreach ($fields as $field) {
            $params = \is_string($field->params ?? null) ? (json_decode($field->params, true) ?: []) : [];
            $rule = (string) ($params['showon'] ?? '');

            if ($rule !== '' && $rule !== '{}' && $rule !== 'null' && $rule !== '[]') {
                self::collectRuleValueIds($rule, $valueIds);
            }
        }

        return ShowonSummary::globalSummaries($fields, self::loadValueLabels(array_keys($valueIds)));
    }

    /** Batch-load labels for value ids, active language else the default (id => label, '#id' fallback). */
    private static function loadValueLabels(array $valueIds): array
    {
        $valueIds = array_values(array_unique(array_map('intval', array_filter($valueIds))));

        if (!$valueIds) {
            return [];
        }

        $labels = [];

        foreach ($valueIds as $id) {
            $labels[$id] = '#' . $id;
        }

        try {
            $names = MultilingualHelper::getRecordsByIds(
                db:                Factory::getContainer()->get('DatabaseDriver'),
                ids:               $valueIds,
                table:             '#__alfa_item_field_values',
                langTableBase:     '#__alfa_item_field_values',
                langPrimaryColumn: 'id_item_field_value',
            );

            foreach ($names as $id => $row) {
                if ((string) ($row['name'] ?? '') !== '') {
                    $labels[(int) $id] = (string) $row['name'];
                }
            }
        } catch (Throwable $e) {
            // Per-language aux table pending resync; keep the '#id' fallbacks.
        }

        return $labels;
    }

    /** Collect the value ids a rule references (for batched label loading). */
    private static function collectRuleValueIds($rule, array &$ids): void
    {
        $rule = \is_array($rule) ? $rule : (json_decode((string) $rule, true) ?: []);

        foreach ($rule['rules'] ?? [] as $child) {
            if (!\is_array($child)) {
                continue;
            }

            if (isset($child['rules'])) {
                self::collectRuleValueIds($child, $ids);

                continue;
            }

            $value = $child['value'] ?? null;

            foreach (\is_array($value) ? $value : [$value] as $one) {
                if (is_numeric($one)) {
                    $ids[(int) $one] = true;
                }
            }
        }
    }

    /**
     * Names of item-field values for the builder, each only for the field its operand names
     * (<field id>.value), in the active language else the default one, whatever the value's
     * publish state. An id of another field, and a value named in neither, are left out.
     *
     * @param array<string, int[]> $idsByOperand Operand => value ids.
     *
     * @return array<string, array<int, string>> Operand => [value id => name].
     *
     * @since  2.0.0
     */
    public static function valueNamesByOperand(array $idsByOperand): array
    {
        if ($idsByOperand === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select([$db->qn('v.id'), $db->qn('v.item_field_id')])
            ->from($db->qn('#__alfa_item_field_values', 'v'))
            ->whereIn($db->qn('v.id'), array_values(array_unique(array_merge(...array_values($idsByOperand)))));

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'v',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_item_field_values',
            langPrimaryColumn: 'id_item_field_value',
        );

        $rows = $db->setQuery($query)->loadObjectList() ?: [];

        $names = [];

        foreach ($rows as $row) {
            $operand = (int) $row->item_field_id . '.value';
            $id = (int) $row->id;

            if ((string) $row->name !== '' && \in_array($id, $idsByOperand[$operand] ?? [], true)) {
                $names[$operand][$id] = (string) $row->name;
            }
        }

        return $names;
    }

    /**
     * Persist the per-item REQUIRED overrides posted by the Variants tab:
     * '' removes the override (inherit the global flag), '0'/'1' pin it.
     *
     * @param int $itemId The item.
     * @param array $payload jform[field_required]: fieldId => ''|'0'|'1'.
     *
     *
     * @since  2.0.0
     */
    public static function saveItemFieldRequired(int $itemId, array $payload): void
    {
        foreach ($payload as $fieldId => $value) {
            $fieldId = (int) $fieldId;
            $value = (string) $value;
            $config = FieldParams::read(FieldParams::SCOPE_ITEM, $itemId, $fieldId)->toArray();

            if ($value === '') {
                if (!\array_key_exists('required', $config)) {
                    continue; // nothing stored, nothing to remove
                }

                unset($config['required']);
            } else {
                $config['required'] = $value === '1' ? '1' : '0';
            }

            FieldParams::write(FieldParams::SCOPE_ITEM, $itemId, $fieldId, $itemId, $config);
        }
    }

    /**
     * The ShowOn state of each field for the visibility buttons, in two batched
     * queries (item-scoped overrides global field-scoped), with the rule's summary:
     *   - 'set'       an item-scoped rule exists here,
     *   - 'inherited' only a global field-definition rule applies,
     *   - 'none'      no rule anywhere, or one naming a field this item lacks (never applied),
     *   - 'invalid'   a rule gating on a later or an informational field (the storefront drops it).
     *
     * @return array<int, array{state: string, summary: string}> field id => its state and the rule's summary in words.
     *
     * @since  2.0.0
     */
    public static function getShowonDisplay(int $itemId, array $fields, array $allFields = [], ?array $presentFieldIds = null, ?array $roleRank = null): array
    {
        if ($itemId <= 0 || !$fields) {
            return [];
        }

        // The full eligible set gives the summary its operand/value labels.
        $labelFields = $allFields ?: $fields;

        // "Present on this item" = a field that actually CONTRIBUTES values here:
        // an option row, an informational pick or a combination (variant) value,
        // exactly the frontend's deriveFields set. A field merely category-eligible
        // but unconfigured on this item is NOT present, so a rule gating on it is
        // dangling: the frontend drops it (the field always shows) and the badge
        // must read "Always shown", never an active "Global".
        //
        // The page already knows this set (option rows, info picks, combination
        // field ids), so it passes it in: no query on the render path. The save
        // controller has no such context and derives it from one combination query.
        $comboValuesByField = null;

        if ($presentFieldIds !== null) {
            $itemFieldIds = array_fill_keys(array_map('intval', $presentFieldIds), true);
        } else {
            $comboValuesByField = self::getItemCombinationValueIdsByField(itemId: $itemId);
            $itemFieldIds = [];

            foreach ($labelFields as $labelField) {
                $isConfigured = !empty($labelField->option_rows)
                    || !empty($labelField->selected_value_ids)
                    || !empty($comboValuesByField[(int) $labelField->id]);

                if ($isConfigured) {
                    $itemFieldIds[(int) $labelField->id] = true;
                }
            }
        }

        // Field role + render-order rank (variation -> option -> informational, then
        // per-item display order) for the ShowOn forward-only guard below. On the
        // render path the page passes it in (no query); the save-back path derives
        // it from the one combination lookup it already makes.
        if ($roleRank === null) {
            $comboValuesByField ??= self::getItemCombinationValueIdsByField(itemId: $itemId);
            $roleRank = self::fieldRoleRank(
                fields: $labelFields,
                comboFieldIdSet: array_fill_keys(array_keys(array_filter($comboValuesByField)), true),
            );
        }

        $itemAll = FieldParams::getItemAll(itemId: $itemId);
        $isRule = static fn (string $rule): bool => $rule !== '' && $rule !== '{}' && $rule !== 'null' && $rule !== '[]';

        $out = [];

        foreach ($fields as $field) {
            $fieldId = (int) $field->id;
            $itemRule = isset($itemAll[$fieldId]) ? (string) $itemAll[$fieldId]->get('showon', '') : '';
            $decoded = $field->params_decoded ?? (\is_string($field->params ?? null) ? (json_decode($field->params, true) ?: []) : []);
            $fieldRule = (string) ($decoded['showon'] ?? '');

            if ($isRule($itemRule)) {
                $state = 'set';
                $effective = $itemRule;
            } elseif ($isRule($fieldRule)) {
                $state = 'inherited';
                $effective = $fieldRule;
            } else {
                $state = 'none';
                $effective = '';
            }

            // Dangling-operand guard (mirrors the frontend resolveEffectiveShowon):
            // a rule gating on a field absent from this item is never applied, so
            // the field is Always shown here; present it as such, not as active.
            if ($effective !== '') {
                foreach (self::ruleOperandFields(rule: $effective) as $operandField) {
                    if (!isset($itemFieldIds[$operandField])) {
                        $state = 'none';
                        $effective = '';

                        break;
                    }
                }
            }

            // Forward-only guard: a still-effective rule may gate only on fields
            // that come BEFORE this one and are interactive (variation/option). A
            // rule reaching a LATER field, or an informational (static) value,
            // cannot be satisfied in the storefront's sequential flow; flag it so
            // the author fixes it (the frontend drops it: the field stays shown).
            if ($effective !== '') {
                $targetRank = $roleRank[$fieldId]['rank'] ?? PHP_INT_MAX;

                foreach (self::ruleOperandFields(rule: $effective) as $operandField) {
                    $operandMeta = $roleRank[$operandField] ?? null;

                    if ($operandMeta !== null && (!self::isInteractiveRole($operandMeta['role']) || $operandMeta['rank'] >= $targetRank)) {
                        $state = 'invalid';

                        break;
                    }
                }
            }

            $out[$fieldId] = [
                'state' => $state,
                'summary' => $effective !== '' ? ShowonSummary::forItemFields(rule: $effective, fields: $labelFields) : '',
            ];
        }

        return $out;
    }

    /**
     * Role + render-order rank of every field PRESENT on an item, in the exact
     * storefront order: variation (0) -> option (1) -> informational (2), then the
     * per-item display order within each. The ShowOn forward-only guard reads this
     * - a field may gate only on fields with a SMALLER rank (shown before it) that
     * are interactive (role <= 1); informational values are static, never a switch.
     *
     * Mirrors the Site ItemFieldsHelper sort so the picker, the badge and the
     * storefront all agree on "earlier than".
     *
     * @param object[] $fields Eligible fields in per-item display order.
     * @param array $comboFieldIdSet Set (fieldId => true) of combination dimensions.
     *
     * @return array<int, array{role:int, rank:int}> field id => role + rank.
     *
     * @since  2.0.0
     */
    public static function fieldRoleRank(array $fields, array $comboFieldIdSet): array
    {
        $meta = [];

        foreach (array_values($fields) as $position => $field) {
            $id = (int) ($field->id ?? 0);

            if ($id <= 0) {
                continue;
            }

            $hasCombo = isset($comboFieldIdSet[(int) $field->id]);
            $hasOption = !empty($field->option_rows);
            $hasInfo = !empty($field->selected_value_ids);

            // Not configured on this item -> not a usable operand, so not ranked.
            if (!$hasCombo && !$hasOption && !$hasInfo) {
                continue;
            }

            $meta[$id] = [
                'role' => $hasCombo ? self::ROLE_VARIATION : ($hasOption ? self::ROLE_OPTION : self::ROLE_INFORMATIONAL),
                'pos' => $position,
            ];
        }

        // Lexicographic (role, per-item position) -> a dense rank, exactly the order
        // the storefront renders the fields in.
        uasort($meta, static fn ($a, $b) => ($a['role'] <=> $b['role']) ?: ($a['pos'] <=> $b['pos']));

        $rank = 0;

        foreach ($meta as &$entry) {
            $entry['rank'] = $rank++;
            unset($entry['pos']);
        }

        return $meta;
    }

    /**
     * The distinct fields a ShowOn rule references as operands, by number (the part
     * before the dot in each `7.value`), walking nested groups. A part that is not a
     * field's number (a key of a field deleted since, in a rule written before
     * 3.0.0) is returned as written, never as 0. Mirrors the Site ItemFieldsHelper
     * so the badge and the frontend agree on which rules are dangling.
     *
     * @param string|array $rule The stored rule (JSON string or decoded array).
     *
     * @return array<int|string> Field numbers, and the parts that name no number as written.
     *
     * @since  2.0.0
     */
    private static function ruleOperandFields($rule): array
    {
        $rule = \is_array($rule) ? $rule : (json_decode((string) $rule, true) ?: []);
        $ids = [];

        self::collectRuleOperands(node: $rule, ids: $ids);

        return array_keys($ids);
    }

    /**
     * Collect the fields a rule node's leaves address, into $ids (field => true): the
     * part before the dot as written, a field's number becoming an int key and
     * anything else staying the text it is.
     *
     * @param array $node A group of the rule.
     * @param array<int|string, true> $ids The fields found so far.
     *
     * @since  2.0.0
     */
    private static function collectRuleOperands(array $node, array &$ids): void
    {
        foreach ($node['rules'] ?? [] as $child) {
            if (!\is_array($child)) {
                continue;
            }

            if (isset($child['rules'])) {
                self::collectRuleOperands(node: $child, ids: $ids);

                continue;
            }

            $field = explode('.', (string) ($child['operand'] ?? ''), 2)[0];

            if ($field !== '') {
                $ids[$field] = true;
            }
        }
    }

    /**
     * Value ids that appear in THIS item's combinations, grouped by field: the
     * in-item subset of each variant field's pool (a value with no combination is
     * never selectable here, so it is not a usable visibility operand value).
     *
     * @param int $itemId The item id.
     *
     * @return array<int, int[]> field id => value ids.
     *
     * @since  2.0.0
     */
    public static function getItemCombinationValueIdsByField(int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->select('v.item_field_id, cv.value_id')
                ->from($db->qn('#__alfa_item_combination_values', 'cv'))
                ->join('INNER', $db->qn('#__alfa_item_combinations', 'c') . ' ON c.id = cv.combination_id')
                ->join('INNER', $db->qn('#__alfa_item_field_values', 'v') . ' ON v.id = cv.value_id')
                ->where('c.item_id = ' . $itemId),
        );

        $out = [];

        foreach ($db->loadObjectList() ?: [] as $row) {
            $out[(int) $row->item_field_id][(int) $row->value_id] = true;
        }

        return array_map('array_keys', $out);
    }

    /**
     * Persist the per-item GROUP order: the relative order of the option/info
     * fields, set by dragging their group headers. Each group posts its field id
     * (jform[field_order][]) in document order, so the running position IS the
     * per-item ordering. Compared against the GLOBAL field ordering: when they
     * match, the override is cleared (NULL -> inherit global, tracks future global
     * reorders); a genuine divergence is pinned as a dense snapshot. Only the
     * `ordering` column is touched, so a field's ShowOn override / plugin config
     * in `params` is never disturbed; rows left holding nothing else are removed.
     *
     * @param int $itemId The item id.
     * @param array $orderedFieldIds Posted field ids in displayed (dragged) order.
     *
     *
     * @since  2.0.0
     */
    public static function saveItemFieldOrder(int $itemId, array $orderedFieldIds): void
    {
        if ($itemId <= 0) {
            return;
        }

        $fieldIds = array_values(array_filter(array_map('intval', $orderedFieldIds), static fn ($id) => $id > 0));

        if (!$fieldIds) {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery(
            $db->getQuery(true)
                ->select([$db->qn('id'), $db->qn('ordering')])
                ->from($db->qn('#__alfa_item_fields'))
                ->whereIn($db->qn('id'), $fieldIds),
        );
        $globalOrder = [];

        foreach ($db->loadObjectList() ?: [] as $row) {
            $globalOrder[(int) $row->id] = (int) $row->ordering;
        }

        $byGlobal = $fieldIds;
        usort($byGlobal, static fn ($a, $b) => ($globalOrder[$a] ?? 0) <=> ($globalOrder[$b] ?? 0));

        if ($byGlobal === $fieldIds) {
            // Back to the global order -> NULL the per-item ordering (inherit), then
            // drop rows that now hold nothing else (no ShowOn override / config).
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->qn('#__alfa_item_field_overrides'))
                    ->set($db->qn('ordering') . ' = NULL')
                    ->where($db->qn('item_id') . ' = ' . $itemId)
                    ->whereIn($db->qn('field_id'), $fieldIds),
            );
            $db->execute();

            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->qn('#__alfa_item_field_overrides'))
                    ->where($db->qn('item_id') . ' = ' . $itemId)
                    ->whereIn($db->qn('field_id'), $fieldIds)
                    ->where($db->qn('ordering') . ' IS NULL')
                    ->where('(' . $db->qn('params') . ' IS NULL OR ' . $db->qn('params') . " IN ('', '{}'))"),
            );
            $db->execute();

            return;
        }

        $values = [];
        $position = 0;

        foreach ($fieldIds as $fieldId) {
            $values[] = '(' . $itemId . ', ' . $fieldId . ', ' . $position++ . ')';
        }

        $db->setQuery(
            'INSERT INTO ' . $db->qn('#__alfa_item_field_overrides')
            . ' (' . $db->qn('item_id') . ', ' . $db->qn('field_id') . ', ' . $db->qn('ordering') . ')'
            . ' VALUES ' . implode(', ', $values)
            . ' ON DUPLICATE KEY UPDATE ' . $db->qn('ordering') . ' = VALUES(' . $db->qn('ordering') . ')',
        );
        $db->execute();
    }

    /**
     * Reset the per-item field-order override of the given fields back to the
     * global default: NULL their ordering, then drop override rows that now hold
     * nothing else (no ShowOn / plugin config). Used when the last combination is
     * deleted, so the dimension order no longer lingers on the item.
     *
     * @param int $itemId The item primary key.
     * @param int[] $fieldIds The fields whose per-item ordering to clear.
     *
     * @since  2.0.0
     */
    private static function resetItemFieldOrder(int $itemId, array $fieldIds): void
    {
        $fieldIds = array_values(array_filter(array_map('intval', $fieldIds)));

        if ($itemId <= 0 || !$fieldIds) {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery(
            $db->getQuery(true)
                ->update($db->qn('#__alfa_item_field_overrides'))
                ->set($db->qn('ordering') . ' = NULL')
                ->where($db->qn('item_id') . ' = ' . $itemId)
                ->whereIn($db->qn('field_id'), $fieldIds),
        );
        $db->execute();

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->qn('#__alfa_item_field_overrides'))
                ->where($db->qn('item_id') . ' = ' . $itemId)
                ->whereIn($db->qn('field_id'), $fieldIds)
                ->where($db->qn('ordering') . ' IS NULL')
                ->where('(' . $db->qn('params') . ' IS NULL OR ' . $db->qn('params') . " IN ('', '{}'))"),
        );
        $db->execute();
    }

    /**
     * Persist the variant dimension order chosen in the generator popup.
     *
     * The combinations grid orders its dimension columns by the per-item field
     * order (`#__alfa_item_field_overrides.ordering`), because combination rows
     * keep only a sorted value signature; they carry no dimension order of their
     * own. So the chosen variant order is slotted back into the item's full field
     * display order (leaving option / informational fields exactly where they are)
     * and handed to the shared {@see self::saveItemFieldOrder()}.
     *
     * @param int $itemId The item primary key.
     * @param int[] $orderedVariantIds Variant field ids in the chosen (dragged) order.
     *
     * @return bool True when the stored field order actually changed.
     * @since  2.0.0
     */
    public static function applyGeneratorFieldOrder(int $itemId, array $orderedVariantIds): bool
    {
        $orderedVariantIds = array_values(array_filter(array_map('intval', $orderedVariantIds)));

        // Nothing to express with fewer than two dimensions.
        if ($itemId <= 0 || count($orderedVariantIds) < 2) {
            return false;
        }

        // The item's full scoped field order as the grid/popup currently shows it.
        $fullOrder = array_map(
            static fn ($field) => (int) $field->id,
            self::getFieldsPopupData(
                itemId:      $itemId,
                categoryIds: self::getItemCategoryIds(itemId: $itemId),
            ),
        );

        // Keep only chosen ids that actually appear, so slots and queue stay aligned.
        $queue = array_values(array_intersect($orderedVariantIds, $fullOrder));

        if (count($queue) < 2) {
            return false;
        }

        $variantSlots = array_flip($queue);
        $reordered = [];

        // Walk the full order; refill each variant slot, in turn, with the chosen
        // sequence, leaving every non-variant field untouched in its position.
        foreach ($fullOrder as $fieldId) {
            $reordered[] = isset($variantSlots[$fieldId]) ? array_shift($queue) : $fieldId;
        }

        if ($reordered === $fullOrder) {
            return false;
        }

        self::saveItemFieldOrder(itemId: $itemId, orderedFieldIds: $reordered);

        return true;
    }

    /**
     * The DIMENSION SET of the item's existing combinations: the distinct
     * field ids their values belong to, in assignment display order. Drives
     * the generator's depth lock and the popup's role chips.
     *
     * @param int $itemId The item id.
     *
     * @return int[] Field ids; empty when the item has no combinations.
     *
     * @since  2.0.0
     */
    public static function getCombinationFieldIds(int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->select('DISTINCT v.item_field_id, f.ordering')
                ->from($db->qn('#__alfa_item_combination_values', 'cv'))
                ->join('INNER', $db->qn('#__alfa_item_combinations', 'c')
                    . ' ON c.id = cv.combination_id AND c.item_id = ' . $itemId)
                ->join('INNER', $db->qn('#__alfa_item_field_values', 'v') . ' ON v.id = cv.value_id')
                ->join('INNER', $db->qn('#__alfa_item_fields', 'f') . ' ON f.id = v.item_field_id')
                ->order('f.ordering ASC'),
        );

        return array_map('intval', array_column($db->loadAssocList() ?: [], 'item_field_id'));
    }

    /**
     * Load the item's combinations for the grid: every current row plus a human label
     * built from its value names (current language) and an is_orphan flag
     * (a value of the combination is no longer offered by the item).
     *
     * @param int $itemId The item id.
     * @param int|null $limit Only the first so many, in the grid's order (a screen that lists a bounded number of
     *                        them); null for every one.
     *
     * @return array Combination row objects ordered by ordering.
     *
     * @since  2.0.0
     */
    public static function getCombinations(int $itemId, ?int $limit = null): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $combinations = self::loadCombinationRows(itemId: $itemId, limit: $limit);

        if (!$combinations) {
            return [];
        }

        // Field order follows the PER-ITEM dimension order (set in the generator /
        // grid, stored in #__alfa_item_field_overrides), falling back to the global
        // field ordering (so the variant label reads in the chosen order), then
        // the value ordering.
        $db->setQuery(
            $db->getQuery(true)
                ->select('cv.combination_id, cv.value_id')
                ->from($db->qn('#__alfa_item_combination_values', 'cv'))
                ->join('INNER', $db->qn('#__alfa_item_field_values', 'v') . ' ON v.id = cv.value_id')
                ->join('INNER', $db->qn('#__alfa_item_fields', 'f') . ' ON f.id = v.item_field_id')
                ->join(
                    'LEFT',
                    $db->qn('#__alfa_item_field_overrides', 'ovr')
                    . ' ON ovr.field_id = f.id AND ovr.item_id = ' . $itemId,
                )
                ->whereIn($db->qn('cv.combination_id'), array_map('intval', array_keys($combinations)))
                ->order('COALESCE(ovr.ordering, f.ordering) ASC, f.ordering ASC, f.id ASC, v.ordering ASC, v.id ASC'),
        );
        $links = $db->loadObjectList() ?: [];

        $valueIds = array_values(array_unique(array_map(static fn ($link) => (int) $link->value_id, $links)));

        $names = [];

        if ($valueIds) {
            try {
                // The active language's names, else the default language's.
                $records = MultilingualHelper::getRecordsByIds(
                    db:                $db,
                    ids:               $valueIds,
                    table:             '#__alfa_item_field_values',
                    langTableBase:     '#__alfa_item_field_values',
                    langPrimaryColumn: 'id_item_field_value',
                );

                foreach ($records as $id => $row) {
                    if ((string) ($row['name'] ?? '') !== '') {
                        $names[(int) $id] = (string) $row['name'];
                    }
                }
            } catch (Throwable $e) {
                // Lang aux table pending resync; ids remain.
            }
        }

        // Orphan = the combination references a value that is UNPUBLISHED in
        // the pool (combinations are the per-item source of truth, so the
        // only thing that can invalidate one is the pool itself).
        $published = [];

        if ($valueIds) {
            $db->setQuery(
                $db->getQuery(true)
                    ->select($db->qn('id'))
                    ->from($db->qn('#__alfa_item_field_values'))
                    ->whereIn($db->qn('id'), $valueIds)
                    ->where($db->qn('state') . ' = 1'),
            );
            $published = array_map('intval', $db->loadColumn() ?: []);
        }

        foreach ($combinations as $combination) {
            $combination->value_ids = [];
            $combination->label = '';
            $combination->is_orphan = false;
        }

        foreach ($links as $link) {
            $combination = $combinations[(int) $link->combination_id];
            $valueId = (int) $link->value_id;
            $combination->value_ids[] = $valueId;
            $combination->label .= ($combination->label !== '' ? ' / ' : '') . ($names[$valueId] ?? ('#' . $valueId));

            if (!in_array($valueId, $published, true)) {
                $combination->is_orphan = true;
            }
        }

        $combinationIds = array_map('intval', array_keys($combinations));

        // Price editor rows: full prices (items_prices, combination_id) and
        // adjust deltas (impacts table) merged into ONE editor row list.
        foreach ($combinations as $combination) {
            $combination->price_rows = [];
            $combination->translations = [];
        }

        $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->qn('#__alfa_items_prices'))
                ->whereIn($db->qn('combination_id'), $combinationIds)
                ->order($db->qn('id') . ' ASC'),
        );
        foreach ($db->loadAssocList() ?: [] as $priceRow) {
            $priceRow['_mode'] = $priceRow['mode'] ?? 'price';
            $combinations[(int) $priceRow['combination_id']]->price_rows[] = $priceRow;
        }

        // Each combination owns its gallery (#__alfa_media origin=combination, edited in the Studio popup). The grid
        // shows the first image and counts the rest; the chips count them all.
        $galleries = MediaHelper::getMediaData(origin: 'combination', itemIDs: $combinationIds);

        foreach ($combinations as $combinationId => $combination) {
            $gallery = $galleries[(int) $combinationId] ?? [];
            $combination->media_count = \count($gallery);
            $combination->media_first = $gallery[0] ?? null;
        }

        // SPARSE translatable overrides per content language.
        foreach (self::contentLanguageKeys() as $langSuffix) {
            try {
                $db->setQuery(
                    $db->getQuery(true)
                        ->select('*')
                        ->from($db->qn('#__alfa_item_combinations_' . $langSuffix))
                        ->whereIn($db->qn('id_item_combination'), $combinationIds),
                );
                foreach ($db->loadAssocList() ?: [] as $translation) {
                    $combinations[(int) $translation['id_item_combination']]->translations[$langSuffix] = $translation;
                }
            } catch (Throwable $e) {
                // Aux table not created yet: overrides simply absent.
            }
        }

        return array_values($combinations);
    }

    /**
     * One combination, fully loaded for the Studio popup (price editor rows,
     * translations, override columns, chips data).
     *
     * @param int $itemId The owning item id.
     * @param int $combinationId The combination id.
     *
     *
     * @since  2.0.0
     */
    public static function getCombination(int $itemId, int $combinationId): ?object
    {
        foreach (self::getCombinations(itemId: $itemId) as $combination) {
            if ((int) $combination->id === $combinationId) {
                return $combination;
            }
        }

        return null;
    }

    /**
     * The translatable per-combination override columns, derived from the
     * item form definitions (fields carrying a multilingual_table attribute).
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    public static function combinationTranslatableFields(): array
    {
        return array_keys(array_filter(
            self::getCombinationOverrideDescriptors(),
            static fn ($descriptor) => $descriptor->multilingual,
        ));
    }

    /**
     * Content language flat-key suffixes (en-GB -> en_gb).
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    public static function contentLanguageKeys(): array
    {
        $keys = [];

        foreach (\Joomla\CMS\Language\LanguageHelper::getLanguages('lang_code') as $code => $language) {
            $keys[] = strtolower(str_replace('-', '_', $code));
        }

        return $keys;
    }

    /**
     * Why deleting combinations of a product would be refused, read now and before anything is written: what holds
     * every deletion back (the product itself still holds stock, or its stock figures disagree with its stock records)
     * and, for each combination, the stock it still holds or the open order lines that still need its stock. The
     * variants grid asks it as its delete is pressed (item.combinationDeleteCheck) and the item save asks it again
     * before it writes (combinationSaveRefusals()), so a delete refused at the button is refused at the save too. Only
     * current combinations of the product are judged. Order history alone refuses nothing: the save archives such a
     * combination. The product and variant names the texts carry are escaped, their order lines linked.
     *
     * @param int $itemId The product.
     * @param int[] $combinationIds The combinations to delete.
     *
     * @return array{product: string[], variants: array<int, string>} What holds every deletion back, and one text for
     *                                                                each combination held back, by id.
     *
     * @since  3.0.0
     */
    public static function combinationDeleteRefusals(int $itemId, array $combinationIds): array
    {
        if ($itemId <= 0) {
            return ['product' => [], 'variants' => []];
        }

        $deletedIds = self::deletableIds(
            existing: self::loadCombinationRows(itemId: $itemId),
            deletedCombinationIds: implode(',', array_map('intval', $combinationIds)),
        );

        if ($deletedIds === []) {
            return ['product' => [], 'variants' => []];
        }

        return self::deleteRefusalsOf(itemId: $itemId, deletedIds: $deletedIds, inventory: new InventoryService());
    }

    /**
     * The variants grid's delete check answered (item.combinationDeleteCheck): of the variants chosen, the ones nothing
     * holds back, and for the others the body of the dialog that says why and what to do, drawn by the layout
     * combinations.deleterefused (an administrator template's override first). What holds the product back holds every
     * variant chosen back. Nothing is written.
     *
     * @param int $itemId The product.
     * @param int[] $combinationIds The variants chosen.
     *
     * @return array{allowed: list<int>, refused: bool, html: string}
     *
     * @since  3.0.0
     */
    public static function combinationDeleteAnswer(int $itemId, array $combinationIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $combinationIds), static fn (int $id): bool => $id > 0)));
        $refusals = self::combinationDeleteRefusals(itemId: $itemId, combinationIds: $ids);

        if ($refusals['product'] === [] && $refusals['variants'] === []) {
            return ['allowed' => $ids, 'refused' => false, 'html' => ''];
        }

        $held = $refusals['product'] !== [] ? $ids : array_map('intval', array_keys($refusals['variants']));
        $labels = array_intersect_key(self::combinationLabels(itemId: $itemId), $refusals['variants']);

        return [
            'allowed' => array_values(array_diff($ids, $held)),
            'refused' => true,
            'html' => LayoutHelper::render('combinations.deleterefused', [
                'product' => $refusals['product'],
                'variants' => $refusals['variants'],
                'labels' => $labels,
            ], null, ['component' => 'com_alfa', 'client' => 1]),
        ];
    }

    /**
     * The refusals of combinationDeleteRefusals() for combinations already known to be current combinations of the
     * product.
     *
     * @param int $itemId The product.
     * @param int[] $deletedIds Current combinations of the product.
     * @param InventoryService $inventory The inventory service.
     *
     * @return array{product: string[], variants: array<int, string>}
     *
     * @since  3.0.0
     */
    private static function deleteRefusalsOf(int $itemId, array $deletedIds, InventoryService $inventory): array
    {
        $product = [];
        $productStock = self::heldBlockers(blockers: $inventory->retirementBlockers(itemId: $itemId, combinationIds: [0]));

        if ($productStock !== []) {
            $product[] = self::stockHeldText(itemId: $itemId, key: 'COM_ALFA_COMBI_CHANGE_PARENT_STOCK', blockers: $productStock, markup: true);
        }

        try {
            $inventory->assertProjectionsAgree(itemId: $itemId);
        } catch (InventoryProjectionMismatchException $e) {
            $product[] = Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE');
        }

        return [
            'product' => $product,
            'variants' => self::deletionBlockedTexts(
                itemId: $itemId,
                blockers: $inventory->retirementBlockers(itemId: $itemId, combinationIds: $deletedIds),
            ),
        ];
    }

    /**
     * Why the combinations grid would refuse a save, decided before anything is
     * written: the item form runs it before the product row is saved, so a
     * refused grid never leaves a half-saved product behind.
     *
     * The texts are the ones saveCombinations() throws for the same payload.
     * Deleting combinations is refused while the product itself still holds
     * stock, while the product's stock figures disagree with its stock records,
     * and for every deleted combination that still holds stock (on hand or
     * reserved at any location, an open reservation, a pending stock effect).
     * An open order line that still has stock to deduct from the product itself
     * or from a deleted combination refuses it too, and the text names each
     * such line. Order history alone never refuses a deletion: such a
     * combination is archived.
     * A changed stock figure is refused when it is not a number or arrives
     * without the figure it was rendered with, when one figure cannot express
     * the combination's stock, and when the inventory service would refuse the
     * target. A figure on a combination that does not track stock, or no longer
     * exists, is not a refusal: the save reports it as not applied.
     * A price cell whose change would remove the variant's custom discount
     * (switching its full price to an adjustment, or clearing its price) is
     * refused: the custom discount is switched off in the variant's Edit window.
     * A price cell that would take the variant below zero is refused (PriceFloor), judged against the product's prices
     * as the save leaves them: the product's own rows the same save writes, when it writes them.
     *
     * @param int $itemId The product.
     * @param array $payload The jform[combinations] array.
     * @param string $deletedCombinationIds Comma list of ids to delete.
     * @param array|null $productRows The product's own price rows the same save writes (jform[prices]); null when it
     *                                writes none, and the stored ones stand.
     *
     * @return string[] Translated refusal texts; empty when the save may run.
     *
     * @since  2.0.0
     */
    public static function combinationSaveRefusals(int $itemId, array $payload, string $deletedCombinationIds, ?array $productRows = null): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $existing = self::loadCombinationRows(itemId: $itemId);
        $deletedIds = self::deletableIds(existing: $existing, deletedCombinationIds: $deletedCombinationIds);
        $inventory = new InventoryService();
        $refusals = [];

        if ($deletedIds !== []) {
            $deleteRefusals = self::deleteRefusalsOf(itemId: $itemId, deletedIds: $deletedIds, inventory: $inventory);
            array_push($refusals, ...$deleteRefusals['product'], ...array_values($deleteRefusals['variants']));
        }

        foreach (self::gridStockEdits(itemId: $itemId, existing: $existing, payload: $payload, deletedIds: $deletedIds) as $combinationId => $edit) {
            $decision = self::gridStockDecision(
                itemId: $itemId,
                combinationId: $combinationId,
                posted: $edit['posted'],
                baseline: $edit['baseline'],
            );

            if ($decision['action'] === 'refuse') {
                $refusals[] = $decision['text'];
            } elseif ($decision['action'] === 'apply') {
                array_push($refusals, ...self::targetProblemTexts(
                    itemId: $itemId,
                    combinationId: $combinationId,
                    problems: $inventory->validateTargets(
                        itemId: $itemId,
                        combinationId: $combinationId,
                        targets: [$decision['location'] => $decision['target']],
                        assumeTracked: false,
                    ),
                ));
            }
        }

        // Price cells, judged by the rule the save writes them by, on one read of
        // the rows of every changed cell.
        $cells = [];

        foreach ($payload as $combinationId => $row) {
            $combinationId = (int) $combinationId;
            $row = (array) $row;

            if (!isset($existing[$combinationId]) || \in_array($combinationId, $deletedIds, true)) {
                continue;
            }

            $quick = (array) ($row['quick'] ?? []);
            $changes = self::quickCellChanges(
                quick:    $quick,
                baseline: \is_array($row['quick_baseline'] ?? null) ? $row['quick_baseline'] : null,
            );

            if ($changes !== []) {
                $cells[$combinationId] = ['quick' => $quick, 'changes' => $changes];
            }
        }

        $priceRows = $cells === [] ? [] : self::variantPriceRows(combinationIds: array_keys($cells), lock: false);
        $labels = null;
        $lowest = null;

        foreach ($cells as $combinationId => $cell) {
            $plan = self::quickRowPlan(rows: $priceRows[$combinationId] ?? [], quick: $cell['quick'], changes: $cell['changes']);

            if ($plan['action'] === 'refuse') {
                $labels ??= self::combinationLabels(itemId: $itemId);
                $refusals[] = self::keepsDiscountText(label: $labels[$combinationId] ?? ('#' . $combinationId));
            }

            if ($plan['action'] === 'invalid') {
                $labels ??= self::combinationLabels(itemId: $itemId);
                $refusals[] = self::invalidPriceText(label: $labels[$combinationId] ?? ('#' . $combinationId), value: (string) ($cell['quick']['value'] ?? ''));

                continue;
            }

            // A price comes down to zero, never below: a price below zero, or a decrease by more than 100% or by more
            // than the product's lowest price.
            $quick = self::quickCell(cell: $cell['quick']);
            $floor = null;

            if ($quick['mode'] === 'price') {
                $floor = PriceFloor::belowZero(figure: $quick['value']) ? 'price' : null;
            } else {
                // The product's prices as this save leaves them: the rows it writes, else the stored ones.
                $lowest ??= ['price' => PriceFloor::lowestOf(itemId: $itemId, rows: $productRows)];
                $floor = PriceFloor::changeRefusal(operation: $quick['operation'], figure: $quick['value'], lowest: $lowest['price'], target: $quick['target']);
            }

            if ($floor !== null) {
                $labels ??= self::combinationLabels(itemId: $itemId);
                $label = self::escapedText(text: $labels[$combinationId] ?? ('#' . $combinationId));
                $value = self::escapedText(text: $quick['value']);
                $refusals[] = match ($floor) {
                    'price' => Text::sprintf('COM_ALFA_COMBI_PRICE_BELOW_ZERO', $label, $value),
                    PriceFloor::PERCENT => Text::sprintf('COM_ALFA_COMBI_ADJUST_PERCENT_RANGE', $label, $value),
                    PriceFloor::AMOUNT => Text::sprintf('COM_ALFA_COMBI_ADJUST_BELOW_ZERO', $label, $value, self::escapedText(text: PriceFloor::shownLowest(lowest: (array) $lowest['price'], target: $quick['target']))),
                    default => Text::sprintf('COM_ALFA_COMBI_ADJUST_SIGNED', $label, $value),
                };
            }
        }

        return $refusals;
    }

    /**
     * Persist the combinations GRID, only the quick-edits the rows expose:
     * SKU, name, stock, status, the default radio, the price cell (the single
     * any-context price row, see upsertQuickRow()), and deletions. Everything
     * else (identity, every other price row, a price row's custom discount and
     * Enabled state, overrides, texts, gallery) belongs to the Studio popup
     * and is saved atomically by saveSingleCombination().
     * The grid sees the item's current combinations only; a posted archived
     * one is ignored like a vanished one.
     *
     * One transaction. When the save deletes combinations, changes a stock
     * figure or changes a combination's publication, its first statement locks
     * the product's stock records, the inventory service's lock order, so an
     * order reserving a surviving combination at the same moment waits instead
     * of deadlocking. Then:
     *  - deletions are refused while the product itself holds stock, while its
     *    figures disagree with its stock records, while a deleted
     *    combination still holds stock, or while an open order line still has
     *    stock to deduct from the product itself or from a deleted
     *    combination. Nothing is written off. A deleted
     *    combination that order history names (an order line was sold as it,
     *    or an order line's stock was bound to it) is the stock identity that
     *    history is fulfilled, cancelled and returned against, so the
     *    inventory service archives it: the row, its translations and its
     *    stock records (all at zero) stay, and its value links, prices, cart
     *    lines, gallery and field settings go, as for a deleted one; the save
     *    then warns which combinations were archived. The other deleted
     *    combinations' stock records are retired and their rows deleted.
     *    Only current combinations are deleted: a requested id whose row has
     *    already gone, or is archived, is left alone, stock records included;
     *  - publication changes go through the inventory service, which keeps the
     *    product's available figure in step with its published combinations;
     *  - a changed stock figure converges the combination's stock at its one
     *    location through the inventory service. A figure posted back exactly as
     *    it was rendered moves nothing, so units sold while the grid was open
     *    are never put back;
     *  - a price cell writes only what the operator changed on the page; an edit
     *    that would remove a custom discount is refused.
     * A refusal throws the merchant-readable text of
     * combinationSaveRefusals() and rolls everything back. A figure that cannot
     * apply because the combination does not track stock, or is gone, is
     * reported as a warning once the save has committed.
     *
     * @param int $itemId The saved item id.
     * @param array $payload The jform[combinations] array.
     * @param string $defaultId The chosen default combination id.
     * @param string $deletedCombinationIds Comma list of ids to delete (or archive).
     *
     *
     * @throws RuntimeException When the save is refused; nothing is written.
     *
     * @since  2.0.0
     */
    public static function saveCombinations(int $itemId, array $payload, string $defaultId, string $deletedCombinationIds): void
    {
        if ($itemId <= 0) {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $existing = self::loadCombinationRows(itemId: $itemId);

        // DDL commits implicitly, so the variant language tables are made
        // BEFORE the transaction opens.
        self::ensureCombinationLangSchema();

        $deletedIds = self::deletableIds(existing: $existing, deletedCombinationIds: $deletedCombinationIds);
        $stockEdits = self::gridStockEdits(itemId: $itemId, existing: $existing, payload: $payload, deletedIds: $deletedIds);

        // Publication changes of the surviving rows (an unticked box posts nothing).
        $stateChanges = [];

        foreach ($payload as $combinationId => $row) {
            $combinationId = (int) $combinationId;

            if (!isset($existing[$combinationId]) || \in_array($combinationId, $deletedIds, true)) {
                continue;
            }

            $postedState = ((string) (((array) $row)['state'] ?? '') === '1') ? 1 : 0;

            if ($postedState !== (int) $existing[$combinationId]->state) {
                $stateChanges[$combinationId] = $postedState;
            }
        }

        $stockChanged = false;

        foreach ($stockEdits as $edit) {
            $stockChanged = $stockChanged || self::gridFigureChanged(posted: $edit['posted'], baseline: $edit['baseline']);
        }

        $inventory = new InventoryService();
        $warnings = [];

        $db->transactionStart(true);

        try {
            if ($deletedIds !== [] || $stateChanges !== [] || $stockChanged) {
                $inventory->lockItemStock(itemId: $itemId);
            }

            // Dimension set captured BEFORE any deletion, used to reset the per-item
            // field order when this save removes the last combination (handled below).
            $dimensionFieldIds = self::getCombinationFieldIds(itemId: $itemId);

            $archivedIds = [];

            if ($deletedIds !== []) {
                // A discount rule's rows that name them go with them; a rule they would leave naming no product would
                // reach every product, so the removal is refused and nothing of this save stays (DiscountUnits).
                DiscountUnits::forgetCombinations(db: $db, combinationIds: $deletedIds);

                $removal = self::retireDeletedUnits(inventory: $inventory, itemId: $itemId, deletedIds: $deletedIds);
                $archivedIds = $removal['archived'];
                array_push($warnings, ...$removal['warnings']);
            }

            if ($stateChanges !== []) {
                $inventory->changeCombinationState(
                    itemId: $itemId,
                    states: $stateChanges,
                    context: InventoryContext::ambient(),
                );
            }

            $labels = null;

            foreach ($stockEdits as $combinationId => $edit) {
                $reason = self::applyCombinationStockEdit(
                    itemId: $itemId,
                    combinationId: $combinationId,
                    posted: $edit['posted'],
                    baseline: $edit['baseline'],
                );

                if ($reason !== null) {
                    $labels ??= self::combinationLabels(itemId: $itemId);
                    $warnings[] = Text::sprintf(
                        'COM_ALFA_COMBI_STOCK_NOT_APPLIED',
                        self::escapedText(text: $labels[$combinationId] ?? ('#' . $combinationId)),
                        $reason,
                    );
                }
            }

            // Removed combinations, deleted and archived alike, lose their value
            // links, price rows (both modes), cart lines, own gallery and field
            // settings. A deleted one also loses its translations and its row. An
            // archived one keeps both, stops being the default and stays only as
            // the stock identity of its order history. Order snapshots survive by
            // design.
            if ($deletedIds !== []) {
                foreach (
                    [
                        '#__alfa_item_combination_values' => 'combination_id',
                        '#__alfa_items_prices' => 'combination_id',
                    ] as $tableName => $column
                ) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->qn($tableName))
                            ->whereIn($db->qn($column), $deletedIds),
                    );
                    $db->execute();
                }

                // A LIVE CART LINE NAMING THIS VARIANT DIES WITH IT: field rows
                // first, exactly as ItemModel::delete() does when the whole product
                // goes. Left behind, the line points at an id that no longer
                // exists or is no longer sold: the cart re-prices it at the BASE
                // price for a variant the shopper configured, checkout freezes the
                // dead reference into the order line, and the inventory claim
                // targets a unit that cannot take one.
                //
                // A cart is not a claim on stock: the retirement above refuses the
                // delete for reservations, pending stock effects and held stock,
                // and for nothing weaker. A line whose variant is gone or archived
                // cannot be priced or fulfilled, so the LINE goes; this is
                // line-family removal, not a withdrawn selection, and the
                // repository takes the line's field rows with it and stamps the
                // carts that lost one.
                //
                // This runs INSIDE the transaction opened above, so the
                // repository's savepoint-aware envelope nests within it: a failure
                // here rolls back to its own savepoint and throws, the catch below
                // rolls the whole save back, and the combinations and their cart
                // lines stand or fall together.
                (new CartRepository($db))->removeLinesForCombinations($deletedIds);

                MediaHelper::deleteMediaForItems(itemIds: $deletedIds, origin: 'combination');

                // Per-variation field plugin configs of the removed combinations.
                FieldParams::deleteForVariants(scope: FieldParams::SCOPE_COMBINATION, scopeIds: $deletedIds);

                // The back-in-stock requests for them: a variant gone or archived is never back in stock.
                (new StockAlerts($db))->forgetCombinations(itemId: $itemId, combinationIds: $deletedIds);

                $hardDeletedIds = array_values(array_diff($deletedIds, $archivedIds));

                if ($hardDeletedIds !== []) {
                    MultilingualHelper::deleteMultilingualData(
                        ids:               $hardDeletedIds,
                        primaryColumnName: 'id_item_combination',
                        tableName:         '#__alfa_item_combinations',
                    );

                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->qn('#__alfa_item_combinations'))
                            ->whereIn($db->qn('id'), $hardDeletedIds),
                    );
                    $db->execute();

                    // Their own shipping and payment lists go with them.
                    ItemMethods::forgetCombinations(db: $db, combinationIds: $hardDeletedIds);
                }

                if ($archivedIds !== []) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->update($db->qn('#__alfa_item_combinations'))
                            ->set($db->qn('default_on') . ' = 0')
                            ->where($db->qn('item_id') . ' = ' . $itemId)
                            ->whereIn($db->qn('id'), $archivedIds),
                    );
                    $db->execute();
                }

                // Related links to a removed combination, or to values no combination left carries, go with it.
                RelatedItems::forgetVanished(db: $db, linkedItemIds: [$itemId], cause: RelatedLinksChangedEvent::CAUSE_COMBINATION);
            }

            // Last combination removed -> the per-item dimension order has no more
            // meaning; reset those fields to the default (global) order so a fresh
            // generation starts clean (mirrors "delete to change the dimension set").
            if ($deletedIds && !array_diff(array_map('intval', array_keys($existing)), $deletedIds)) {
                self::resetItemFieldOrder(itemId: $itemId, fieldIds: $dimensionFieldIds);
            }

            $defaultCombinationId = (int) $defaultId;

            // Name quick-edit baseline: what is stored right now, read once for the
            // whole grid (one query per language) so an untouched name costs no
            // write at all; the aux tables are only opened for real edits.
            $storedNames = self::loadCombinationNames(itemId: $itemId);

            // Drag-to-reorder: the grid rows post in document (dragged) order, so
            // the running position IS the variation ordering (loadCombinationRows
            // reads ORDER BY ordering, so the grid renders back in the saved order).
            $position = 0;

            foreach ($payload as $combinationId => $row) {
                $combinationId = (int) $combinationId;

                if (!isset($existing[$combinationId]) || \in_array($combinationId, $deletedIds, true)) {
                    continue;
                }

                $row = (array) $row;

                // Publication is written by the inventory service above; the stock
                // cell is a command, never a column write.
                $update = (object) [
                    'id' => $combinationId,
                    'sku' => (string) ($row['sku'] ?? ''),
                    'default_on' => ($combinationId === $defaultCombinationId) ? 1 : 0,
                    'ordering' => $position++,
                    'modified_by' => (int) Factory::getApplication()->getIdentity()?->id,
                ];

                $db->updateObject('#__alfa_item_combinations', $update, 'id', true);

                // Quick edit (grid column): the SINGLE any-context price row, a full
                // 'price' OR a +/-/% 'adjust' on the item price, written only where
                // the operator changed it on the page. Conditioned/multiple rows and a
                // row's custom discount belong to the Studio.
                self::upsertQuickRow(
                    itemId:        $itemId,
                    combinationId: $combinationId,
                    quick:         (array) ($row['quick'] ?? []),
                    baseline:      \is_array($row['quick_baseline'] ?? null) ? $row['quick_baseline'] : null,
                );

                // Name quick-edit (grid column): hand the writer ONLY the languages
                // whose name actually changed. It is sparse per column, so the
                // Studio's descriptions and stock messages are untouched either way.
                $nameEdits = [];

                foreach (self::contentLanguageKeys() as $langSuffix) {
                    $key = 'name_' . $langSuffix;

                    if (!\array_key_exists($key, $row)) {
                        continue;
                    }

                    $postedName = trim((string) $row[$key]);

                    if ($postedName !== (string) ($storedNames[$combinationId][$langSuffix] ?? '')) {
                        $nameEdits[$key] = $postedName;
                    }
                }

                if ($nameEdits) {
                    self::saveCombinationTranslations(combinationId: $combinationId, row: $nameEdits);
                }
            }

            // An archived combination is never the default: when it was, the
            // first published combination takes its place.
            if ($archivedIds !== []) {
                self::ensureOnePublishedDefault(itemId: $itemId);
            }

            // What the inventory service announces for this save waits for this commit.
            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        foreach ($warnings as $warning) {
            Factory::getApplication()->enqueueMessage($warning, 'warning');
        }
    }

    /**
     * The grid's price cells alone, as a screen that changes the variants' prices and nothing else of them posts them
     * (the items list's price window): each variant's cell (quick) and the cell as it was drawn (quick_baseline), any
     * other key dropped.
     *
     * @param array $payload The posted cells, by combination id.
     *
     * @return array<int, array{quick: array, quick_baseline?: array}> By combination id.
     *
     * @since  3.0.0
     */
    public static function priceCells(array $payload): array
    {
        $cells = [];

        foreach ($payload as $combinationId => $row) {
            $combinationId = (int) $combinationId;

            if ($combinationId <= 0 || !\is_array($row) || !\is_array($row['quick'] ?? null)) {
                continue;
            }

            $cells[$combinationId] = ['quick' => $row['quick']];

            if (\is_array($row['quick_baseline'] ?? null)) {
                $cells[$combinationId]['quick_baseline'] = $row['quick_baseline'];
            }
        }

        return $cells;
    }

    /**
     * Write the grid's price cells alone (priceCells()): each current combination's cell by the writer the grid's save
     * uses for it (upsertQuickRow()), so only what was changed on the page is written, and nothing else of a variant
     * (its SKU, name, stock, state, order, default) is touched. The refusals are the grid's (combinationSaveRefusals()
     * judges the same cells before a save writes anything). One transaction: a refusal rolls every cell back and is
     * thrown with its sentence.
     *
     * @param int $itemId The product.
     * @param array $payload The posted cells, by combination id.
     *
     * @throws RuntimeException When a cell is refused; nothing is written.
     *
     * @since  3.0.0
     */
    public static function savePriceCells(int $itemId, array $payload): void
    {
        $cells = self::priceCells(payload: $payload);

        if ($itemId <= 0 || $cells === []) {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $existing = self::loadCombinationRows(itemId: $itemId);

        $db->transactionStart(true);

        try {
            foreach ($cells as $combinationId => $cell) {
                // A cell of a combination gone or archived since the page was drawn is passed over, as the grid does.
                if (!isset($existing[$combinationId])) {
                    continue;
                }

                self::upsertQuickRow(
                    itemId:        $itemId,
                    combinationId: $combinationId,
                    quick:         $cell['quick'],
                    baseline:      $cell['quick_baseline'] ?? null,
                );
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }
    }

    /**
     * The grid's stock cells alone, as a screen that changes the variants' stock and nothing else of them posts them (the
     * items list's stock window): each variant's figure (stock) and the figure its cell was drawn with
     * (stock_baseline), any other key dropped. combinationSaveRefusals() judges them as it judges the grid's.
     *
     * @param array $payload The posted cells, by combination id.
     *
     * @return array<int, array{stock: string, stock_baseline?: string}> By combination id.
     *
     * @since  3.0.0
     */
    public static function stockCells(array $payload): array
    {
        $cells = [];

        foreach ($payload as $combinationId => $row) {
            $combinationId = (int) $combinationId;

            if ($combinationId <= 0 || !\is_array($row) || !\array_key_exists('stock', $row) || !\is_scalar($row['stock'])) {
                continue;
            }

            $cells[$combinationId] = ['stock' => (string) $row['stock']];

            if (\array_key_exists('stock_baseline', $row) && \is_scalar($row['stock_baseline'])) {
                $cells[$combinationId]['stock_baseline'] = (string) $row['stock_baseline'];
            }
        }

        return $cells;
    }

    /**
     * Write the grid's stock cells alone (stockCells()): each current combination's changed figure converged to through
     * the stock ledger by the writer the grid's save uses for it (applyCombinationStockEdit()), so a figure posted back
     * as it was drawn moves nothing, and nothing else of a variant (its SKU, name, prices, state, order, default) is
     * touched. Under the product's stock-record lock, in one transaction: a refusal rolls every cell back and is thrown
     * with its sentence. A figure for a variant that does not track stock, or went, is passed over and said, as the
     * grid's save says it.
     *
     * @param int $itemId The product.
     * @param array $payload The posted cells, by combination id.
     *
     * @throws RuntimeException When a figure is refused; nothing is written.
     *
     * @since  3.0.0
     */
    public static function saveStockCells(int $itemId, array $payload): void
    {
        $cells = self::stockCells(payload: $payload);

        if ($itemId <= 0 || $cells === []) {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $existing = self::loadCombinationRows(itemId: $itemId);
        $edits = self::gridStockEdits(itemId: $itemId, existing: $existing, payload: $cells, deletedIds: []);
        $changed = false;

        foreach ($edits as $edit) {
            $changed = $changed || self::gridFigureChanged(posted: $edit['posted'], baseline: $edit['baseline']);
        }

        if (!$changed) {
            return;
        }

        $warnings = [];
        $labels = null;

        $db->transactionStart(true);

        try {
            (new InventoryService())->lockItemStock(itemId: $itemId);

            foreach ($edits as $combinationId => $edit) {
                $reason = self::applyCombinationStockEdit(
                    itemId: $itemId,
                    combinationId: $combinationId,
                    posted: $edit['posted'],
                    baseline: $edit['baseline'],
                );

                if ($reason !== null) {
                    $labels ??= self::combinationLabels(itemId: $itemId);
                    $warnings[] = Text::sprintf(
                        'COM_ALFA_COMBI_STOCK_NOT_APPLIED',
                        self::escapedText(text: $labels[$combinationId] ?? ('#' . $combinationId)),
                        $reason,
                    );
                }
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        foreach ($warnings as $warning) {
            Factory::getApplication()->enqueueMessage($warning, 'warning');
        }
    }

    /**
     * The variants' stock by location alone, as a screen that changes the variants' stock and nothing else of them
     * posts it on a shop with several locations (the items list's stock window): each variant's figure at each location
     * ([stock][location]) and the figure it was drawn with ([stock_baseline][location]), as the variant's Edit window
     * posts its stock section; any other key dropped.
     *
     * @param array $payload The posted cells, by combination id.
     *
     * @return array<int, array{stock: array<int, string>, stock_baseline: array<int, string>}> By combination id, in
     *                                                                                          the shape posted.
     *
     * @since  3.0.0
     */
    public static function locationStockCells(array $payload): array
    {
        $cells = [];

        foreach ($payload as $combinationId => $row) {
            $combinationId = (int) $combinationId;

            if ($combinationId <= 0 || !\is_array($row) || !\is_array($row['stock'] ?? null)) {
                continue;
            }

            $cell = ['stock' => [], 'stock_baseline' => []];

            foreach (array_keys($cell) as $key) {
                foreach (\is_array($row[$key] ?? null) ? $row[$key] : [] as $locationId => $figure) {
                    if ((int) $locationId > 0 && \is_scalar($figure)) {
                        $cell[$key][(int) $locationId] = (string) $figure;
                    }
                }
            }

            if ($cell['stock'] !== []) {
                $cells[$combinationId] = $cell;
            }
        }

        return $cells;
    }

    /**
     * How many figures the cells hold (locationStockCells()): the work a save of them asks for.
     *
     * @param array<int, array{stock: array<int, string>, stock_baseline: array<int, string>}> $cells The cells.
     *
     * @since  3.0.0
     */
    public static function locationStockFigures(array $cells): int
    {
        return array_sum(array_map(static fn (array $cell): int => \count($cell['stock']), $cells));
    }

    /**
     * What the variant Edit window's stock section would refuse of each variant's figures (studioStockPlan(), no
     * tracking switch), before anything is written: a figure that is not a number or was posted without the figure it
     * was drawn with, a target the inventory service would refuse. Each refusal names its variant.
     *
     * @param int $itemId The product.
     * @param array<int, array{stock: array<int, string>, stock_baseline: array<int, string>}> $cells locationStockCells().
     *
     * @return string[] Translated refusal texts; empty when the save may run.
     *
     * @since  3.0.0
     */
    public static function locationStockRefusals(int $itemId, array $cells): array
    {
        $refusals = [];
        $labels = null;

        foreach ($cells as $combinationId => $cell) {
            $plan = self::studioStockPlan(
                itemId: $itemId,
                combinationId: $combinationId,
                row: [],
                postedStock: $cell['stock'],
                postedBaseline: $cell['stock_baseline'],
                postedOpening: [],
            );

            foreach ($plan['refusals'] as $refusal) {
                $labels ??= self::combinationLabels(itemId: $itemId);
                $refusals[] = Text::sprintf(
                    'COM_ALFA_STOCK_WINDOW_VARIANT_REFUSED',
                    self::escapedText(text: $labels[$combinationId] ?? ('#' . $combinationId)),
                    $refusal,
                );
            }
        }

        return $refusals;
    }

    /**
     * THE VARIANTS GRID'S BULK STOCK: the figures the window was given, one per enabled stock location (an empty box is
     * no figure), set for each selected variant that keeps stock. They are a stock window's cells (each figure posted
     * against the variant's figure there now), so they are judged by the variant's Edit window's own rule
     * (locationStockRefusals()) and written by its writer (saveLocationStockCells(): an adjustment through the stock
     * ledger under the product's stock lock, all or nothing), never written into a stock column.
     *
     *   2 variants that keep stock, Default 10, Store A 4  -> each converged to 10 and 4: 2 variants at 2 locations
     *   the same again                                     -> nothing moves: 0 variants
     *   1 variant that keeps no stock among them           -> passed over and named
     *   1 of the 2 stops keeping stock while the save waits
     *   for the product's stock lock                        -> 1 variant at 2 locations, the other said as not applied
     *
     * @param int $itemId The product.
     * @param int[] $combinationIds The selected variants.
     * @param array<int|string, mixed> $figures location id => figure, as posted.
     *
     * @return array{figures: int, variants: int, locations: int, untracked: list<string>, notApplied: list<string>}
     *                                                                                                               How many figures were typed, how many variants had one set, at how many locations (both counting only
     *                                                                                                               the variants set), the variants passed over as keeping no stock (their names), and the sentences of the
     *                                                                                                               variants the writer did not apply (markup, each naming its variant, escaped: the one the save warns
     *                                                                                                               with on the product form).
     *
     * @throws RuntimeException When a figure is not a number, when it is for a location that is disabled or gone by now
     *                          (each named, as markup), or when a target is refused (the refusals, each naming its
     *                          variant, as markup); nothing is written.
     *
     * @since  3.0.0
     */
    public static function bulkLocationStock(int $itemId, array $combinationIds, array $figures): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $enabled = LocationPolicy::enabledIds(db: $db);
        $targets = [];
        // The locations a figure was typed for that take none now: disabled, or gone, since the window was opened.
        $closed = [];

        foreach ($figures as $locationId => $figure) {
            $figure = \is_scalar($figure) ? trim((string) $figure) : '';

            if ($figure === '') {
                continue;
            }

            if (!is_numeric($figure)) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_STOCK_INVALID'));
            }

            if (!\in_array((int) $locationId, $enabled, true)) {
                $closed[] = (int) $locationId;

                continue;
            }

            $targets[(int) $locationId] = $figure;
        }

        if ($closed !== []) {
            $titles = InventoryCommands::locationTitles();

            throw new RuntimeException(implode('<br>', array_map(static fn (int $locationId): string => (string) InventoryCommands::problemText(
                itemId:        $itemId,
                combinationId: 0,
                problem:       ['code' => isset($titles[$locationId]) ? 'location_disabled' : 'not_a_location', 'location_id' => $locationId],
                titles:        $titles,
            ), $closed)));
        }

        $report = ['figures' => \count($targets), 'variants' => 0, 'locations' => 0, 'untracked' => [], 'notApplied' => []];

        if ($targets === []) {
            return $report;
        }

        $labels = self::combinationLabels(itemId: $itemId);
        $inventory = new InventoryAvailabilityService();
        $cells = [];
        // The locations each variant's figures move, counted for the variants set.
        $moved = [];

        foreach (array_unique(array_map('intval', $combinationIds)) as $combinationId) {
            if (!isset($labels[$combinationId])) {
                continue;
            }

            if (self::combinationTracks(itemId: $itemId, combinationId: $combinationId) !== true) {
                $report['untracked'][] = $labels[$combinationId];

                continue;
            }

            // Each figure against the variant's figure at that location now: one the same moves nothing.
            $now = [];

            foreach ($inventory->locationBreakdown(itemId: $itemId, combinationId: $combinationId) as $location) {
                $now[(int) $location['location_id']] = InventoryAvailabilityService::formatQuantity(value: (float) $location['physical']);
            }

            $cell = ['stock' => $targets, 'stock_baseline' => array_intersect_key($now + array_fill_keys(array_keys($targets), '0'), $targets)];
            $moves = self::changedLocationFigures(posted: $cell['stock'], baseline: $cell['stock_baseline']);

            if ($moves !== []) {
                $cells[$combinationId] = $cell;
                $moved[$combinationId] = array_keys($moves);
            }
        }

        if ($cells === []) {
            return $report;
        }

        $refusals = self::locationStockRefusals(itemId: $itemId, cells: $cells);

        if ($refusals !== []) {
            throw new RuntimeException(implode('<br>', $refusals));
        }

        // A variant that stopped keeping stock, or went, while the save waited for the product's stock lock is not
        // set: said, and left out of the counts.
        $notApplied = self::saveLocationStockCells(itemId: $itemId, cells: $cells);

        return self::bulkStockCounts(moved: $moved, notApplied: $notApplied) + ['notApplied' => array_values($notApplied)] + $report;
    }

    /**
     * The bulk Set stock's counts, of the variants set alone: those whose figures moved, less those the writer did not
     * apply, and the locations their figures moved at.
     *
     *   moved 11 at 1 and 2, 12 at 2, 13 at 3; 13 not applied  -> 2 variants at 2 locations
     *
     * @param array<int, list<int>> $moved The locations each variant's figures move, by combination id.
     * @param array<int, string> $notApplied The variants the writer did not apply, by combination id.
     *
     * @return array{variants: int, locations: int}
     *
     * @since  3.0.0
     */
    private static function bulkStockCounts(array $moved, array $notApplied): array
    {
        $set = array_diff_key($moved, $notApplied);
        $locations = $set === [] ? [] : array_unique(array_merge(...array_values($set)));

        return ['variants' => \count($set), 'locations' => \count($locations)];
    }

    /**
     * Write the variants' stock by location alone (locationStockCells()), each variant's changed figures converged to
     * through the stock ledger by the writer the variant's Edit window uses (applyCombinationLocationStock(): one
     * adjustment of the variant's changed locations, reservations untouched), so a figure posted back as it was drawn
     * moves nothing and nothing else of a variant is touched. Under the product's stock-record lock, in one transaction:
     * a refusal rolls every variant back and is thrown with its sentence. A variant that does not track stock, or went
     * (read under the lock, so one that stopped while the save waited for it too), is passed over and returned with
     * its sentence, for the caller to say as it speaks: the product form's save as a warning, the grid's bulk Set
     * stock in its answer.
     *
     * @param int $itemId The product.
     * @param array<int, array{stock: array<int, string>, stock_baseline: array<int, string>}> $cells locationStockCells().
     *
     * @return array<int, string> The variants not applied, by combination id: why, in one sentence naming the variant
     *                            (markup, its name escaped). Empty when every variant was set.
     *
     * @throws RuntimeException When a figure is refused; nothing is written.
     *
     * @since  3.0.0
     */
    public static function saveLocationStockCells(int $itemId, array $cells): array
    {
        if ($itemId <= 0 || $cells === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $notApplied = [];

        $db->transactionStart(true);

        try {
            (new InventoryService())->lockItemStock(itemId: $itemId);

            foreach ($cells as $combinationId => $cell) {
                $said = self::applyCombinationLocationStock(
                    itemId: $itemId,
                    combinationId: $combinationId,
                    posted: $cell['stock'],
                    baseline: $cell['stock_baseline'],
                );

                if ($said !== []) {
                    $notApplied[(int) $combinationId] = implode(' ', $said);
                }
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        return $notApplied;
    }

    /**
     * The variants' SKU boxes as a screen that changes other figures of the variants posts them beside those (the items
     * list's price and stock windows): each variant's SKU as typed (sku) and as its box was drawn (sku_baseline), any
     * other key dropped.
     *
     * @param array $payload The posted boxes, by combination id.
     *
     * @return array<int, array{sku: string, sku_baseline: ?string}> By combination id; sku_baseline null when the box
     *                                                               posted none.
     *
     * @since  3.0.0
     */
    public static function skuCells(array $payload): array
    {
        $cells = [];

        foreach ($payload as $combinationId => $row) {
            $combinationId = (int) $combinationId;

            if ($combinationId <= 0 || !\is_array($row) || !\array_key_exists('sku', $row) || !\is_scalar($row['sku'])) {
                continue;
            }

            $baseline = $row['sku_baseline'] ?? null;
            $cells[$combinationId] = ['sku' => (string) $row['sku'], 'sku_baseline' => \is_scalar($baseline) ? (string) $baseline : null];
        }

        return $cells;
    }

    /**
     * A SKU as typed into a box, as it is stored: an identifier, never markup, so tags are stripped, and trimmed.
     *
     * @param string $typed What was typed.
     *
     * @since  3.0.0
     */
    public static function skuText(string $typed): string
    {
        return trim(InputFilter::getInstance()->clean($typed, 'string'));
    }

    /**
     * The SKU boxes that change a SKU: a box of a current combination of the product, posted otherwise than it was
     * drawn and otherwise than the SKU stored now. A box posted back as it was drawn changes nothing, so a SKU changed
     * elsewhere while the box was open is not put back; a box of a combination deleted or archived meanwhile is passed
     * over, as the variants grid passes it over.
     *
     * @param int $itemId The product.
     * @param array<int, array{sku: string, sku_baseline: ?string}> $cells skuCells().
     *
     * @return array<int, string> The new SKU of each changed combination, as stored, by combination id.
     *
     * @since  3.0.0
     */
    public static function changedSkus(int $itemId, array $cells): array
    {
        if ($itemId <= 0 || $cells === []) {
            return [];
        }

        $existing = self::loadCombinationRows(itemId: $itemId);
        $changed = [];

        foreach ($cells as $combinationId => $cell) {
            if (!isset($existing[$combinationId])) {
                continue;
            }

            $sku = self::skuText(typed: (string) $cell['sku']);

            if ($cell['sku_baseline'] !== null && $sku === self::skuText(typed: $cell['sku_baseline'])) {
                continue;
            }

            if ($sku !== trim((string) $existing[$combinationId]->sku)) {
                $changed[(int) $combinationId] = $sku;
            }
        }

        return $changed;
    }

    /**
     * What changed SKUs (changedSkus()) the save would refuse before anything is written: a SKU longer than the
     * catalogue's columns hold, or one with a control character. Each refusal names its variant. An empty SKU is taken:
     * the variant then has none of its own. A SKU another product or variant holds is refused inside the save, by the
     * SKU registry (SkuIndex::keep()), as the product form's is.
     *
     * @param int $itemId The product.
     * @param array<int, string> $skus changedSkus().
     * @param bool $markup Whether the texts are shown as markup (the variant names escaped) or as plain text.
     *
     * @return string[] Translated refusal texts; empty when the save may run.
     *
     * @since  3.0.0
     */
    public static function skuRefusals(int $itemId, array $skus, bool $markup): array
    {
        $refusals = [];
        $labels = null;

        foreach ($skus as $combinationId => $sku) {
            if ($sku === '' || SkuIndex::wellFormed(sku: $sku)) {
                continue;
            }

            $labels ??= self::combinationLabels(itemId: $itemId);
            $label = $labels[$combinationId] ?? ('#' . $combinationId);

            $refusals[] = Text::sprintf(
                'COM_ALFA_STOCK_WINDOW_VARIANT_REFUSED',
                $markup ? self::escapedText(text: $label) : $label,
                mb_strlen($sku) > SkuIndex::MAX_LENGTH
                    ? Text::sprintf('COM_ALFA_INLINE_SKU_TOO_LONG', SkuIndex::MAX_LENGTH)
                    : Text::_('COM_ALFA_SKU_INVALID'),
            );
        }

        return $refusals;
    }

    /**
     * Write changed SKUs (changedSkus()): for each variant its SKU and who changed it, nothing else of it, in one
     * transaction. The caller keeps the SKU registry in its own transaction afterwards (SkuIndex::keep()): a SKU another
     * product or variant holds, or that two of these variants take, refuses the caller's whole save there and nothing
     * of it is kept, as the product form's save refuses it.
     *
     * @param int $itemId The product.
     * @param array<int, string> $skus changedSkus().
     *
     * @return int How many variants' SKUs were written.
     *
     * @since  3.0.0
     */
    public static function writeSkus(int $itemId, array $skus): int
    {
        if ($itemId <= 0 || $skus === []) {
            return 0;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $userId = (int) Factory::getApplication()->getIdentity()?->id;
        $written = 0;

        $db->transactionStart(true);

        try {
            foreach ($skus as $combinationId => $sku) {
                $combinationId = (int) $combinationId;

                $db->setQuery(
                    $db->getQuery(true)
                        ->update($db->quoteName('#__alfa_item_combinations'))
                        ->set($db->quoteName('sku') . ' = :sku')
                        ->set($db->quoteName('modified_by') . ' = :user')
                        ->where($db->quoteName('id') . ' = :id')
                        ->where($db->quoteName('item_id') . ' = :item')
                        ->bind(':sku', $sku)
                        ->bind(':user', $userId, ParameterType::INTEGER)
                        ->bind(':id', $combinationId, ParameterType::INTEGER)
                        ->bind(':item', $itemId, ParameterType::INTEGER),
                )->execute();
                $written++;
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        return $written;
    }

    /**
     * The inventory half of a grid deletion, inside the caller's transaction
     * and after its stock-record lock. The product's own stock must be clear,
     * its figures must agree with its stock records and every deleted
     * combination must hold no stock, where an open order line that still has
     * stock to deduct from the product itself or from a deleted combination
     * counts as held; each check refuses before anything is
     * written. Then the inventory service archives every deleted combination
     * that order history names (an order line was sold as it, or an order
     * line's stock was bound to it): its row and its stock records, all at
     * zero, stay as the stock identity that history is fulfilled, cancelled
     * and returned against. The other deleted combinations' stock records are
     * retired, all at zero, with no movement.
     *
     * @param InventoryService $inventory The inventory service.
     * @param int $itemId The product.
     * @param int[] $deletedIds Current combinations of the product being deleted.
     *
     * @return array{archived: int[], warnings: string[]} The archived combinations,
     *                                                    and one translated warning for each, naming it escaped for the markup it
     *                                                    is shown in, to show once the save has committed.
     *
     * @throws RuntimeException With the merchant-readable refusal.
     *
     * @since  2.0.0
     */
    private static function retireDeletedUnits(InventoryService $inventory, int $itemId, array $deletedIds): array
    {
        try {
            $inventory->assertUnitsClear(itemId: $itemId, combinationIds: [0]);
        } catch (InventoryUnitRetirementException $e) {
            throw new RuntimeException(
                self::stockHeldText(itemId: $itemId, key: 'COM_ALFA_COMBI_CHANGE_PARENT_STOCK', blockers: $e->blockers, markup: true),
                0,
                $e,
            );
        }

        try {
            $inventory->assertProjectionsAgree(itemId: $itemId);
        } catch (InventoryProjectionMismatchException $e) {
            throw new RuntimeException(Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE'), 0, $e);
        }

        try {
            $inventory->assertUnitsClear(itemId: $itemId, combinationIds: $deletedIds);
        } catch (InventoryUnitRetirementException $e) {
            throw new RuntimeException(
                implode(' ', self::deletionBlockedTexts(itemId: $itemId, blockers: $e->blockers)),
                0,
                $e,
            );
        }

        $history = self::orderHistoryCombinationIds(itemId: $itemId, combinationIds: $deletedIds);
        $archivedIds = array_values(array_intersect($deletedIds, array_keys($history)));
        $retiredIds = array_values(array_diff($deletedIds, $archivedIds));
        $warnings = [];

        if ($archivedIds !== []) {
            // Named while they are still current combinations with value links.
            $labels = self::combinationLabels(itemId: $itemId);

            foreach ($archivedIds as $combinationId) {
                $warnings[] = Text::sprintf(
                    'COM_ALFA_COMBI_ARCHIVED_ORDER_HISTORY',
                    self::escapedText(text: $labels[$combinationId] ?? ('#' . $combinationId)),
                    $history[$combinationId],
                );
            }
        }

        try {
            if ($retiredIds !== []) {
                $inventory->retireUnits(
                    itemId: $itemId,
                    combinationIds: $retiredIds,
                    sourceType: 'catalog_edit',
                    sourceId: $itemId,
                    context: InventoryContext::ambient(),
                );
            }

            if ($archivedIds !== []) {
                $inventory->archiveUnits(
                    itemId: $itemId,
                    combinationIds: $archivedIds,
                    sourceType: 'catalog_edit',
                    sourceId: $itemId,
                    context: InventoryContext::ambient(),
                );
            }
        } catch (InventoryUnitRetirementException $e) {
            throw new RuntimeException(
                implode(' ', self::deletionBlockedTexts(itemId: $itemId, blockers: $e->blockers)),
                0,
                $e,
            );
        }

        return ['archived' => $archivedIds, 'warnings' => $warnings];
    }

    /**
     * Studio per-location breakdown: converge each CHANGED location to its
     * posted figure through the inventory service, in one transaction that
     * first locks the product's stock records.
     *
     * A location counts as changed only when its figure differs from the one
     * the Studio rendered for it ($baseline), compared as the back office prints
     * quantities; an untouched figure moves nothing, so units sold while the
     * Studio was open are never put back. An empty figure is no command. The
     * targets are checked by the inventory service before anything moves, and
     * a refused target refuses the whole breakdown. A figure that would lower
     * the stock at its location below what open orders reserve there, or lower
     * stock already below it, is refused in the inventory service's own
     * sentence, escaped once, also when that reservation is made while the
     * breakdown waits for its lock.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param array $posted location_id => figure as posted.
     * @param array $baseline location_id => figure as rendered.
     *
     * @return string[] Translated warnings for figures that could not apply
     *                  (the combination does not track stock, or is gone).
     *
     * @throws RuntimeException When a figure is not a number, has no rendered
     *                          figure to compare with, or its target is refused.
     *
     * @since  2.0.0
     */
    public static function applyCombinationLocationStock(int $itemId, int $combinationId, array $posted, array $baseline): array
    {
        $changes = self::changedLocationFigures(posted: $posted, baseline: $baseline);

        if ($changes === []) {
            return [];
        }

        $tracks = self::combinationTracks(itemId: $itemId, combinationId: $combinationId);

        if ($tracks !== true) {
            return [self::notAppliedText(itemId: $itemId, combinationId: $combinationId, tracks: $tracks)];
        }

        // The breakdown moves as a whole or not at all: one adjustment, the changed figures its lines.
        $adjustment = InventoryCommands::adjust()->source(type: 'catalog_edit', id: $itemId)->by(context: InventoryContext::ambient());

        foreach ($changes as $locationId => $target) {
            $adjustment->set(itemId: $itemId, combinationId: $combinationId, locationId: $locationId, quantity: $target);
        }

        $outcome = $adjustment->apply();
        $problems = self::targetProblemTexts(itemId: $itemId, combinationId: $combinationId, problems: $outcome->problemsAsStated());

        if ($problems !== []) {
            throw new RuntimeException(implode(' ', $problems));
        }

        // Reserved while waiting for its lock: the breakdown rolled back, and the operator reads why.
        if ($outcome->failure instanceof InventoryReservedFloorException) {
            throw new RuntimeException(message: self::escapedText(text: $outcome->failure->operatorMessage()), previous: $outcome->failure);
        }

        // The combination stopped tracking stock, or went, while waiting for its lock: not applied, and said.
        if ($outcome->failure !== null && !$outcome->failure instanceof InventoryUnitException) {
            throw $outcome->failure;
        }

        if ($outcome->applied) {
            return [];
        }

        return [self::notAppliedText(
            itemId: $itemId,
            combinationId: $combinationId,
            tracks: self::combinationTracks(itemId: $itemId, combinationId: $combinationId),
        )];
    }

    /**
     * Apply one grid stock cell. The cell is a command only when its posted
     * figure differs from the figure it was rendered with ($baseline), compared
     * as the back office prints quantities; the ledger is converged to the
     * posted figure through the inventory service's adjustTo(), never shifted by
     * a difference against a stored column.
     *
     * One figure applies only while it can express the combination's stock: a
     * single enabled location and no stock held anywhere else. The target is
     * checked by the inventory service first and a refusal throws its text. A
     * figure that would lower the stock at the location below what open orders
     * reserve there, or lower stock already below it, is refused in the
     * inventory service's own sentence, escaped once.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param string|null $posted The posted figure; null = no figure posted.
     * @param string|null $baseline The figure the cell was rendered with.
     *
     * @return string|null Null when applied or nothing to do; otherwise the
     *                     translated reason it was not applied.
     *
     * @throws RuntimeException When the figure is refused.
     *
     * @since  2.0.0
     */
    private static function applyCombinationStockEdit(int $itemId, int $combinationId, ?string $posted, ?string $baseline): ?string
    {
        $decision = self::gridStockDecision(
            itemId: $itemId,
            combinationId: $combinationId,
            posted: $posted,
            baseline: $baseline,
        );

        if ($decision['action'] === 'none') {
            return null;
        }

        if ($decision['action'] === 'refuse') {
            throw new RuntimeException($decision['text']);
        }

        if ($decision['action'] === 'skip') {
            return $decision['text'];
        }

        $outcome = InventoryCommands::adjust()
            ->source(type: 'catalog_edit', id: $itemId)
            ->by(context: InventoryContext::ambient())
            ->set(itemId: $itemId, combinationId: $combinationId, locationId: $decision['location'], quantity: $decision['target'])
            ->apply();
        $problems = self::targetProblemTexts(itemId: $itemId, combinationId: $combinationId, problems: $outcome->problemsAsStated());

        if ($problems !== []) {
            throw new RuntimeException(implode(' ', $problems));
        }

        // Below what open orders reserve there: the grid save rolls back, and the operator reads why.
        if ($outcome->failure instanceof InventoryReservedFloorException) {
            throw new RuntimeException(message: self::escapedText(text: $outcome->failure->operatorMessage()), previous: $outcome->failure);
        }

        // The combination stopped tracking stock, or went, while waiting for its lock: not applied, and said.
        if ($outcome->failure !== null && !$outcome->failure instanceof InventoryUnitException) {
            throw $outcome->failure;
        }

        if ($outcome->applied) {
            return null;
        }

        return self::notTrackedReason(
            itemId: $itemId,
            combinationId: $combinationId,
            tracks: self::combinationTracks(itemId: $itemId, combinationId: $combinationId),
        );
    }

    /**
     * What one grid stock cell asks for, decided without writing anything.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param string|null $posted The posted figure; null = no figure posted.
     * @param string|null $baseline The figure the cell was rendered with.
     *
     * @return array{action: string, text: ?string, location: ?int, target: ?float}
     *                                                                              'none': nothing to do; 'refuse': text says why; 'skip': the combination
     *                                                                              does not track stock or is gone, text is the reason; 'apply': converge
     *                                                                              location to target.
     *
     * @since  2.0.0
     */
    private static function gridStockDecision(int $itemId, int $combinationId, ?string $posted, ?string $baseline): array
    {
        $decision = ['action' => 'none', 'text' => null, 'location' => null, 'target' => null];

        if (!self::gridFigureChanged(posted: $posted, baseline: $baseline)) {
            return $decision;
        }

        if ($baseline === null || !is_numeric($posted) || !is_numeric($baseline)) {
            return ['action' => 'refuse', 'text' => Text::_('COM_ALFA_INLINE_STOCK_INVALID')] + $decision;
        }

        $tracks = self::combinationTracks(itemId: $itemId, combinationId: $combinationId);

        if ($tracks !== true) {
            return [
                'action' => 'skip',
                'text' => self::notTrackedReason(itemId: $itemId, combinationId: $combinationId, tracks: $tracks),
            ] + $decision;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $enabledLocationIds = LocationPolicy::enabledIds(db: $db);

        if ($enabledLocationIds === []) {
            return ['action' => 'refuse', 'text' => Text::_('COM_ALFA_INLINE_STOCK_NO_LOCATION')] + $decision;
        }

        $unitRows = self::combinationStockByLocation(itemId: $itemId)[$combinationId] ?? [];
        $locationId = self::gridStockLocation(unitRows: $unitRows, enabledLocationIds: $enabledLocationIds);

        if ($locationId === null) {
            $involved = $enabledLocationIds;

            foreach ($unitRows as $rowLocationId => $unitRow) {
                if (abs((float) $unitRow['physical']) > InventoryAvailabilityService::QUANTITY_TOLERANCE) {
                    $involved[] = (int) $rowLocationId;
                }
            }

            return [
                'action' => 'refuse',
                'text' => Text::sprintf('COM_ALFA_ITEM_STOCK_PLAIN_AMBIGUOUS', \count(array_unique($involved))),
            ] + $decision;
        }

        return ['action' => 'apply', 'text' => null, 'location' => $locationId, 'target' => (float) $posted];
    }

    /**
     * Whether a posted stock figure is a command at all: posted, and not the
     * figure it was rendered with as the back office prints quantities. A
     * figure with a missing or unreadable baseline counts as changed, so it is
     * refused rather than ignored.
     *
     * @param string|null $posted The posted figure; null = none posted.
     * @param string|null $baseline The figure it was rendered with.
     *
     *
     * @since  2.0.0
     */
    private static function gridFigureChanged(?string $posted, ?string $baseline): bool
    {
        if ($posted === null) {
            return false;
        }

        if ($baseline === null || !is_numeric($posted) || !is_numeric($baseline)) {
            return true;
        }

        return InventoryAvailabilityService::formatQuantity(value: (float) $posted)
            !== InventoryAvailabilityService::formatQuantity(value: (float) $baseline);
    }

    /**
     * The location the combinations grid's single stock figure edits, or null
     * when one figure cannot express the combination's stock: there is not
     * exactly one enabled location, or stock is held at any other location.
     * The grid renders an input only when this answers a location, and the
     * grid save applies a figure only at the location it answers.
     *
     * @param array<int, array{physical: float, reserved: float}> $unitRows The combination's stock by location
     *                                                                      ({@see self::combinationStockByLocation()}).
     * @param int[] $enabledLocationIds Enabled location ids.
     *
     *
     * @since  2.0.0
     */
    public static function gridStockLocation(array $unitRows, array $enabledLocationIds): ?int
    {
        if (\count($enabledLocationIds) !== 1) {
            return null;
        }

        $locationId = (int) reset($enabledLocationIds);

        foreach ($unitRows as $rowLocationId => $unitRow) {
            if ((int) $rowLocationId !== $locationId
                && abs((float) $unitRow['physical']) > InventoryAvailabilityService::QUANTITY_TOLERANCE
            ) {
                return null;
            }
        }

        return $locationId;
    }

    /**
     * Every combination stock record of an item, read in one query for the
     * grid: physical and reserved quantity per combination and location.
     *
     * @param int $itemId The item.
     * @param int[]|null $combinationIds The combinations read; null for every one (the grid's).
     *
     * @return array<int, array<int, array{physical: float, reserved: float}>> [combination_id => [location_id => figures]]
     *
     * @since  2.0.0
     */
    public static function combinationStockByLocation(int $itemId, ?array $combinationIds = null): array
    {
        if ($itemId <= 0 || $combinationIds === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->qn(['combination_id', 'location_id', 'quantity', 'reserved_quantity']))
            ->from($db->qn('#__alfa_inventory_stock'))
            ->where($db->qn('item_id') . ' = ' . $itemId)
            ->where($db->qn('combination_id') . ' > 0');

        if ($combinationIds !== null) {
            $query->whereIn($db->qn('combination_id'), array_map('intval', $combinationIds));
        }

        $db->setQuery($query);

        $byCombination = [];

        foreach ($db->loadObjectList() ?: [] as $stockRow) {
            $byCombination[(int) $stockRow->combination_id][(int) $stockRow->location_id] = [
                'physical' => (float) $stockRow->quantity,
                'reserved' => (float) $stockRow->reserved_quantity,
            ];
        }

        return $byCombination;
    }

    /**
     * What the Studio's stock section of one save asks for, and why it would be
     * refused, decided before anything is written.
     *
     * The stock-tracking transition comes from the combination's effective
     * setting before (its stored override, else the product's, else untracked)
     * and after (the posted override, else the product's, else untracked):
     *  - 'on': the product's figures must agree with its stock records, and an
     *    explicit opening figure is required for every location the Studio
     *    rendered (the enabled ones and any holding stock), 0 included; the
     *    openings are the targets and are checked as tracked targets;
     *  - 'off': the product's figures must agree with its stock records and no
     *    open reservation may hold the combination's stock, and no open order
     *    line placed as a stock claim may still rely on the combination (asked
     *    only when no reservation refuses: the switch is refused for one of
     *    the two, as the inventory service refuses it);
     *  - none: every changed per-location figure (different from the figure it
     *    was rendered with) is a target, checked by the inventory service.
     * An opening figure posted without the switch to tracked is refused rather
     * than dropped.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param array $row jform[combinations][<id>] from the Studio.
     * @param array $postedStock jform[combination_inventory_stock]: location => figure.
     * @param array $postedBaseline jform[combination_inventory_stock_baseline]: location => rendered figure.
     * @param array $postedOpening jform[combination_opening_stock]: location => opening figure.
     *
     * @return array{transition: ?string, targets: array<int, float>, refusals: string[]}
     *                                                                                    transition 'on', 'off' or null; the targets the save would apply (the
     *                                                                                    openings for 'on'); translated refusal texts, empty when the save may run.
     *
     * @since  2.0.0
     */
    public static function studioStockPlan(
        int $itemId,
        int $combinationId,
        array $row,
        array $postedStock,
        array $postedBaseline,
        array $postedOpening,
    ): array {
        $plan = ['transition' => null, 'targets' => [], 'refusals' => []];
        $tracking = self::studioTracking(itemId: $itemId, combinationId: $combinationId, row: $row, lock: false);

        // A combination that is not the item's is refused by the save itself.
        if ($tracking === null) {
            return $plan;
        }

        $inventory = new InventoryService();
        $plan['transition'] = $tracking['transition'];

        if ($tracking['transition'] !== null) {
            try {
                $inventory->assertProjectionsAgree(itemId: $itemId);
            } catch (InventoryProjectionMismatchException $e) {
                $plan['refusals'][] = Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE');
            }
        }

        // Opening figures apply only in the save that switches tracking on.
        // Posted without that switch they would change nothing, so the save is
        // refused instead of dropping them: a combination that will not track
        // stock says why; one that already does has no rendered figure to
        // compare them with.
        $openingPosted = array_filter(
            $postedOpening,
            static fn ($figure): bool => !\is_scalar($figure) || trim((string) $figure) !== '',
        ) !== [];

        if ($tracking['transition'] !== 'on' && $openingPosted) {
            $plan['refusals'][] = $tracking['after']
                ? Text::_('COM_ALFA_INLINE_STOCK_INVALID')
                : self::notAppliedText(itemId: $itemId, combinationId: $combinationId, tracks: false);
        }

        if ($tracking['transition'] === 'off') {
            $reservations = $inventory->countActiveReservations(
                itemId: $itemId,
                combinationIds: [$combinationId],
                lock: false,
            );

            if ($reservations > 0) {
                $plan['refusals'][] = Text::sprintf('COM_ALFA_INVENTORY_TRACKING_OFF_RESERVED', $reservations);

                return $plan;
            }

            // Open order lines placed as stock claims rely on the combination's
            // stock whether or not anything is reserved for them. They are asked
            // for only when no reservation refuses, as the inventory service
            // judges the switch: one reason, the reservations first. This read
            // takes no lock; the save judges both again under the service's locks.
            $relying = $inventory->relyingOpenLines(
                itemId: $itemId,
                combinationIds: [$combinationId],
                lock: false,
            );

            if ($relying['lines'] > 0) {
                $plan['refusals'][] = InventoryTrackingException::openLinesText(
                    lines: $relying['lines'],
                    orders: $relying['orders'],
                );
            }

            return $plan;
        }

        if ($tracking['transition'] === 'on') {
            $openings = [];
            $complete = true;

            foreach ((new InventoryAvailabilityService())->locationBreakdown(itemId: $itemId, combinationId: $combinationId) as $location) {
                $openings[(int) $location['location_id']] = null;
            }

            foreach ($postedOpening as $locationId => $figure) {
                $figure = trim((string) $figure);

                if ($figure !== '' || \array_key_exists((int) $locationId, $openings)) {
                    $openings[(int) $locationId] = $figure;
                }
            }

            foreach ($openings as $locationId => $figure) {
                if ($figure === null || $figure === '' || !is_numeric($figure)) {
                    $complete = false;

                    continue;
                }

                $plan['targets'][$locationId] = (float) $figure;
            }

            if (!$complete) {
                $plan['refusals'][] = Text::_('COM_ALFA_INVENTORY_TRACKING_OPENING_REQUIRED');
            }

            if ($plan['targets'] !== []) {
                array_push($plan['refusals'], ...self::targetProblemTexts(
                    itemId: $itemId,
                    combinationId: $combinationId,
                    problems: $inventory->validateTargets(
                        itemId: $itemId,
                        combinationId: $combinationId,
                        targets: $plan['targets'],
                        assumeTracked: true,
                    ),
                ));
            }

            return $plan;
        }

        try {
            $plan['targets'] = self::changedLocationFigures(posted: $postedStock, baseline: $postedBaseline);
        } catch (RuntimeException $e) {
            $plan['refusals'][] = ErrorText::of($e);

            return $plan;
        }

        if ($plan['targets'] !== [] && $tracking['before']) {
            array_push($plan['refusals'], ...self::targetProblemTexts(
                itemId: $itemId,
                combinationId: $combinationId,
                problems: $inventory->validateTargets(
                    itemId: $itemId,
                    combinationId: $combinationId,
                    targets: $plan['targets'],
                    assumeTracked: false,
                ),
            ));
        }

        return $plan;
    }

    /**
     * What the stock-tracking switch of the last saveSingleCombination() call
     * did, for the caller's warning about stock records kept on a combination
     * that stopped tracking stock.
     *
     * @return array{operation_id: ?string, movements: int, kept_rows: int, kept_on_hand: float}|null
     *                                                                                                The inventory service's changeTracking() result, or null when that
     *                                                                                                save changed no unit's tracking.
     *
     * @since  2.0.0
     */
    public static function lastTrackingChange(): ?array
    {
        return self::$lastTrackingChange;
    }

    /**
     * The per-location figures of a Studio post that differ from the figures
     * the Studio rendered, compared as the back office prints quantities. An
     * empty figure is no command.
     *
     * @param array $posted location_id => figure as posted.
     * @param array $baseline location_id => figure as rendered.
     *
     * @return array<int, float> location_id => target.
     *
     * @throws RuntimeException When a figure is not a number or has no rendered figure.
     *
     * @since  2.0.0
     */
    private static function changedLocationFigures(array $posted, array $baseline): array
    {
        $changes = [];

        foreach ($posted as $locationId => $figure) {
            $locationId = (int) $locationId;
            $figure = trim((string) $figure);

            if ($figure === '') {
                continue;
            }

            $rendered = \array_key_exists($locationId, $baseline) ? trim((string) $baseline[$locationId]) : null;

            if ($locationId <= 0 || $rendered === null || !is_numeric($figure) || !is_numeric($rendered)) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_STOCK_INVALID'));
            }

            if (InventoryAvailabilityService::formatQuantity(value: (float) $figure)
                !== InventoryAvailabilityService::formatQuantity(value: (float) $rendered)
            ) {
                $changes[$locationId] = (float) $figure;
            }
        }

        return $changes;
    }

    /**
     * A combination's stock tracking before and after a Studio post.
     *
     * With $lock the stored settings are current reads under row locks, taken
     * in the inventory service's lock order after the caller has locked the
     * item's stock records: every current combination row of the item by id,
     * then the item row. A tracking switch of the item committing meanwhile
     * then waits for the caller's transaction instead of landing between this
     * decision and the caller's write. An archived combination reads as gone.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param array $row jform[combinations][<id>] from the Studio.
     * @param bool $lock Lock and read current rows (inside a transaction).
     *
     * @return array{before: bool, after: bool, value: ?int, transition: ?string}|null
     *                                                                                 value is the override the post stores (0, 1 or null = follow the
     *                                                                                 product); null when the combination is not a current combination of the item.
     *
     * @since  2.0.0
     */
    private static function studioTracking(int $itemId, int $combinationId, array $row, bool $lock): ?array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if ($lock) {
            // Whole rows by id: a column asked of loadAssocList() answers the whole row when the
            // column is NULL, and NULL is a combination that follows the product.
            $combinationRows = $db->setQuery(
                'SELECT ' . implode(', ', $db->qn(['id', 'manage_stock']))
                . ' FROM ' . $db->qn('#__alfa_item_combinations')
                . ' WHERE ' . $db->qn('item_id') . ' = ' . $itemId
                . ' AND ' . CombinationState::currentSql(column: $db->qn('state'))
                . ' ORDER BY ' . $db->qn('id') . ' FOR UPDATE',
            )->loadAssocList(key: 'id') ?: [];

            $item = $db->setQuery(
                'SELECT ' . $db->qn('manage_stock')
                . ' FROM ' . $db->qn('#__alfa_items')
                . ' WHERE ' . $db->qn('id') . ' = ' . $itemId . ' FOR UPDATE',
            )->loadObject();

            if ($item === null || !\array_key_exists($combinationId, $combinationRows)) {
                return null;
            }

            $stored = $combinationRows[$combinationId]['manage_stock'];
            $storedValue = $stored === null ? null : (int) $stored;
            $itemValue = $item->manage_stock === null ? null : (int) $item->manage_stock;
        } else {
            $stored = $db->setQuery(
                $db->getQuery(true)
                    ->select([$db->qn('c.manage_stock', 'combination_value'), $db->qn('i.manage_stock', 'item_value')])
                    ->from($db->qn('#__alfa_item_combinations', 'c'))
                    ->join('INNER', $db->qn('#__alfa_items', 'i') . ' ON i.id = c.item_id')
                    ->where($db->qn('c.id') . ' = ' . $combinationId)
                    ->where($db->qn('c.item_id') . ' = ' . $itemId)
                    ->where(CombinationState::currentSql(column: $db->qn('c.state'))),
            )->loadObject();

            if ($stored === null) {
                return null;
            }

            $storedValue = $stored->combination_value === null ? null : (int) $stored->combination_value;
            $itemValue = $stored->item_value === null ? null : (int) $stored->item_value;
        }

        $value = \array_key_exists('manage_stock', $row)
            ? self::castCombinationOverride(cast: self::CAST_BOOL, value: $row['manage_stock'])
            : $storedValue;

        $before = ($storedValue ?? $itemValue ?? 0) === 1;
        $after = ((int) ($value ?? $itemValue ?? 0)) === 1;

        return [
            'before' => $before,
            'after' => $after,
            'value' => $value === null ? null : (int) $value,
            'transition' => $before === $after ? null : ($after ? 'on' : 'off'),
        ];
    }

    /**
     * Whether a combination of the item tracks stock: its own setting when it
     * has one, else the product's, else not.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     *
     * @return bool|null Null when the combination is not (or no longer) a
     *                   current combination of the item: gone, archived, or
     *                   its product is archived (every identity of an
     *                   archived product is history only).
     *
     * @since  2.0.0
     */
    private static function combinationTracks(int $itemId, int $combinationId): ?bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $tracks = $db->setQuery(
            $db->getQuery(true)
                ->select('COALESCE(c.manage_stock, i.manage_stock, 0)')
                ->from($db->qn('#__alfa_item_combinations', 'c'))
                ->join('INNER', $db->qn('#__alfa_items', 'i') . ' ON i.id = c.item_id')
                ->where($db->qn('c.id') . ' = ' . $combinationId)
                ->where($db->qn('c.item_id') . ' = ' . $itemId)
                ->where(CombinationState::currentSql(column: $db->qn('c.state')))
                ->where(CombinationState::currentSql(column: $db->qn('i.state'))),
        )->loadResult();

        return $tracks === null ? null : (int) $tracks === 1;
    }

    /**
     * Why a stock figure could not apply to a combination: it does not track
     * stock, its product is archived, it is archived, or it no longer exists.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param bool|null $tracks The combination's tracking; null = it is not a current combination.
     *
     * @return string Translated reason.
     *
     * @since  2.0.0
     */
    private static function notTrackedReason(int $itemId, int $combinationId, ?bool $tracks): string
    {
        if ($tracks !== null) {
            return Text::_('COM_ALFA_COMBI_STOCK_REASON_UNTRACKED');
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $itemState = $db->setQuery(
            $db->getQuery(true)
                ->select($db->qn('state'))
                ->from($db->qn('#__alfa_items'))
                ->where($db->qn('id') . ' = ' . $itemId),
        )->loadResult();

        // An archived product takes no stock figure on any of its identities.
        if ($itemState !== null && !CombinationState::isCurrent(state: $itemState)) {
            return Text::_('COM_ALFA_ITEM_STOCK_REASON_ARCHIVED');
        }

        $archived = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->qn('#__alfa_item_combinations'))
                ->where($db->qn('id') . ' = ' . $combinationId)
                ->where($db->qn('item_id') . ' = ' . $itemId)
                ->where($db->qn('state') . ' = ' . CombinationState::ARCHIVED),
        )->loadResult() > 0;

        return Text::_($archived ? 'COM_ALFA_COMBI_STOCK_REASON_ARCHIVED' : 'COM_ALFA_COMBI_STOCK_REASON_GONE');
    }

    /**
     * The warning for a combination whose stock figure was not applied. Every
     * screen shows it as markup, so the variant's name is escaped here, once.
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param bool|null $tracks The combination's tracking; null = it is not a current combination.
     *
     * @return string Translated warning naming the variant (escaped) and the reason.
     *
     * @since  2.0.0
     */
    private static function notAppliedText(int $itemId, int $combinationId, ?bool $tracks): string
    {
        return Text::sprintf(
            'COM_ALFA_COMBI_STOCK_NOT_APPLIED',
            self::escapedText(text: self::combinationLabels(itemId: $itemId)[$combinationId] ?? ('#' . $combinationId)),
            self::notTrackedReason(itemId: $itemId, combinationId: $combinationId, tracks: $tracks),
        );
    }

    /**
     * Translated texts for the inventory service's target problems
     * ({@see InventoryService::validateTargets()}). A target on a combination
     * that does not track stock, no longer exists, or belongs to an archived
     * product is not a refusal here: the save reports it as not applied. A unit
     * whose figures claim stock without stock records, or that is held until its
     * figures are repaired, is named by the figures the problem carries, in the
     * inventory service's own sentence. So is a target that would lower the
     * stock at its location below what open orders reserve there, or lower
     * stock already below it, with the unit and location names escaped once.
     *
     * @param int $itemId The owning item of the unit the problems belong to.
     * @param int $combinationId The combination the problems belong to.
     * @param array $problems list of {location_id, code, stock?, available?, on_hand?, reserved?, requested?}.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    private static function targetProblemTexts(int $itemId, int $combinationId, array $problems): array
    {
        if ($problems === []) {
            return [];
        }

        $titles = InventoryCommands::locationTitles();
        $texts = [];

        foreach ($problems as $problem) {
            $text = InventoryCommands::problemText(itemId: $itemId, combinationId: $combinationId, problem: (array) $problem, titles: $titles);

            if ($text !== null && !\in_array($text, $texts, true)) {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    /**
     * The inventory service's retirement blockers that actually hold something.
     *
     * @param array $blockers list of {combination_id, rows_not_zero, reserved, active_reservations, pending_effects, open_lines, ...}.
     *
     * @return array The blockers with stock records not at zero, open
     *               reservations, pending stock effects, or open order lines
     *               that still have stock to deduct from the unit.
     *
     * @since  2.0.0
     */
    private static function heldBlockers(array $blockers): array
    {
        return array_values(array_filter(
            array_map(static fn ($blocker): array => (array) $blocker, $blockers),
            static fn (array $blocker): bool => self::holdsStock(blocker: $blocker)
                || (array) ($blocker['open_lines'] ?? []) !== [],
        ));
    }

    /**
     * Whether a retirement blocker holds stock itself: a stock record not at
     * zero, an open reservation or a pending stock effect.
     *
     * @param array $blocker One of the inventory service's retirement blockers.
     *
     *
     * @since  2.0.0
     */
    private static function holdsStock(array $blocker): bool
    {
        return (int) ($blocker['rows_not_zero'] ?? 0) > 0
            || (int) ($blocker['active_reservations'] ?? 0) > 0
            || (int) ($blocker['pending_effects'] ?? 0) > 0;
    }

    /**
     * One message about what still holds the product's own stock, from the
     * inventory service's retirement blockers of that stock: the key's text
     * counting its stock records, reservations and pending stock effects when
     * it holds any, followed by the sentence naming every open order line that
     * still has stock to deduct from it. When only such lines hold it, that
     * sentence stands alone. For a screen that shows it as markup, the names
     * that sentence carries are escaped and its order lines link to their orders.
     *
     * @param int $itemId The product.
     * @param string $key COM_ALFA_COMBI_GENERATE_PARENT_STOCK or COM_ALFA_COMBI_CHANGE_PARENT_STOCK.
     * @param array $blockers list of {rows_not_zero, reserved, active_reservations, pending_effects, open_lines, ...}.
     * @param bool $markup The text is shown as markup (true) or as plain text (false).
     *
     * @return string Translated text.
     *
     * @since  2.0.0
     */
    private static function stockHeldText(int $itemId, string $key, array $blockers, bool $markup): string
    {
        $held = self::heldBlockers(blockers: $blockers);
        $rowsNotZero = 0;
        $reserved = 0.0;
        $activeReservations = 0;
        $pendingEffects = 0;
        $holdsStock = false;

        foreach ($held as $blocker) {
            $rowsNotZero += (int) ($blocker['rows_not_zero'] ?? 0);
            $reserved += (float) ($blocker['reserved'] ?? 0);
            $activeReservations += (int) ($blocker['active_reservations'] ?? 0);
            $pendingEffects += (int) ($blocker['pending_effects'] ?? 0);
            $holdsStock = $holdsStock || self::holdsStock(blocker: $blocker);
        }

        $stockText = Text::sprintf(
            $key,
            $rowsNotZero,
            InventoryAvailabilityService::formatQuantity(value: $reserved),
            $activeReservations,
            $pendingEffects,
        );
        $openLinesText = InventoryUnitRetirementException::openLinesText(itemId: $itemId, blockers: $held, markup: $markup);

        return match (true) {
            $openLinesText === null => $stockText,
            $holdsStock => $stockText . ' ' . $openLinesText,
            default => $openLinesText,
        };
    }

    /**
     * A text that carries names typed in the back office (product names,
     * variant values), escaped once for the markup a refusal or warning is shown in.
     *
     * @param string $text The text.
     *
     *
     * @since  2.0.0
     */
    private static function escapedText(string $text): string
    {
        return htmlspecialchars(string: $text, flags: ENT_QUOTES, encoding: 'UTF-8');
    }

    /**
     * One message per deleted combination that still holds stock or that open
     * order lines still rely on: the stock it holds (records, reservations,
     * pending stock effects) when it holds any, followed by the sentence about the
     * open order lines that still have stock to deduct from it. When only
     * such lines hold it, that sentence stands alone. The variant and product
     * names the texts carry are escaped.
     *
     * @param int $itemId The owning item.
     * @param array $blockers The inventory service's retirement blockers of the deleted combinations.
     *
     * @return array<int, string> Translated texts, one per blocked combination, by combination id.
     *
     * @since  2.0.0
     */
    private static function deletionBlockedTexts(int $itemId, array $blockers): array
    {
        $held = self::heldBlockers(blockers: $blockers);

        if ($held === []) {
            return [];
        }

        $labels = self::combinationLabels(itemId: $itemId);
        $texts = [];

        foreach ($held as $blocker) {
            $combinationId = (int) ($blocker['combination_id'] ?? 0);

            $stockText = Text::sprintf(
                'COM_ALFA_COMBI_DELETE_STOCK_HELD',
                self::escapedText(text: $labels[$combinationId] ?? ('#' . $combinationId)),
                (int) ($blocker['rows_not_zero'] ?? 0),
                InventoryAvailabilityService::formatQuantity(value: (float) ($blocker['reserved'] ?? 0)),
                (int) ($blocker['active_reservations'] ?? 0),
                (int) ($blocker['pending_effects'] ?? 0),
            );
            $openLinesText = InventoryUnitRetirementException::openLinesText(itemId: $itemId, blockers: [$blocker], markup: true);

            $text = match (true) {
                $openLinesText === null => $stockText,
                self::holdsStock(blocker: $blocker) => $stockText . ' ' . $openLinesText,
                default => $openLinesText,
            };
            $texts[$combinationId] = isset($texts[$combinationId]) ? $texts[$combinationId] . ' ' . $text : $text;
        }

        return $texts;
    }

    /**
     * The combinations among $combinationIds that order history names: an order
     * line of the item was sold as it (lines of every order on record, trashed
     * ones included), or an order line's stock was bound to it by a recorded
     * resolution. Such a combination is the stock identity those lines are
     * fulfilled, cancelled and returned against, so it is archived instead of
     * deleted.
     *
     * Both reads take shared locks inside the caller's transaction, so no order
     * line or resolution naming one of them can be recorded between this answer
     * and the deletion.
     *
     * @param int $itemId The owning item.
     * @param int[] $combinationIds Combinations of the item about to be removed.
     *
     * @return array<int, int> combination_id => number of order lines naming it;
     *                         combinations without order history are absent.
     *
     * @since  2.0.0
     */
    private static function orderHistoryCombinationIds(int $itemId, array $combinationIds): array
    {
        $combinationIds = array_values(array_unique(array_filter(
            array_map('intval', $combinationIds),
            static fn (int $combinationId): bool => $combinationId > 0,
        )));

        if ($itemId <= 0 || $combinationIds === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $idList = implode(',', $combinationIds);
        $lines = [];

        $soldAs = $db->setQuery(
            'SELECT ' . implode(', ', $db->qn(['id', 'id_combination']))
            . ' FROM ' . $db->qn('#__alfa_order_items')
            . ' WHERE ' . $db->qn('id_item') . ' = ' . $itemId
            . ' AND ' . $db->qn('id_combination') . ' IN (' . $idList . ')'
            . ' LOCK IN SHARE MODE',
        )->loadObjectList() ?: [];

        foreach ($soldAs as $line) {
            $lines[(int) $line->id_combination][(int) $line->id] = true;
        }

        $boundTo = $db->setQuery(
            'SELECT ' . implode(', ', $db->qn(['order_item_id', 'resolved_combination_id']))
            . ' FROM ' . $db->qn('#__alfa_inventory_line_resolutions')
            . ' WHERE ' . $db->qn('resolved_item_id') . ' = ' . $itemId
            . ' AND ' . $db->qn('resolved_combination_id') . ' IN (' . $idList . ')'
            . ' LOCK IN SHARE MODE',
        )->loadObjectList() ?: [];

        foreach ($boundTo as $resolution) {
            $lines[(int) $resolution->resolved_combination_id][(int) $resolution->order_item_id] = true;
        }

        return array_map('count', $lines);
    }

    /**
     * The grid labels of an item's combinations (value names in the current
     * language), for messages that name a variant.
     *
     * @param int $itemId The item.
     *
     * @return array<int, string> combination_id => label.
     *
     * @since  2.0.0
     */
    private static function combinationLabels(int $itemId): array
    {
        $labels = [];

        foreach (self::getCombinations(itemId: $itemId) as $combination) {
            $labels[(int) $combination->id] = (string) $combination->label !== ''
                ? (string) $combination->label
                : '#' . (int) $combination->id;
        }

        return $labels;
    }

    /**
     * The requested deletions that name a combination still in the table.
     *
     * @param array $existing The item's combination rows keyed by id.
     * @param string $deletedCombinationIds Comma list of requested ids.
     *
     * @return int[]
     *
     * @since  2.0.0
     */
    private static function deletableIds(array $existing, string $deletedCombinationIds): array
    {
        $requested = array_values(array_filter(array_map('intval', explode(',', $deletedCombinationIds))));

        return array_values(array_intersect($requested, array_map('intval', array_keys($existing))));
    }

    /**
     * The grid stock cells a payload posts for surviving combinations.
     *
     * Each figure is compared with the figure its cell was rendered with (stock_baseline), which the grid renders
     * beside every stock input: 0 for a combination with no stock yet. A save that posts a figure with no
     * stock_baseline at all, a programmatic save that rendered no grid, is compared with the figure the grid renders
     * now, as a programmatic save of the product's own stock figure is. A stock_baseline posted empty counts as
     * missing, and the figure is refused rather than ignored.
     *
     * @param int $itemId The item.
     * @param array $existing The item's combination rows keyed by id.
     * @param array $payload The jform[combinations] array.
     * @param int[] $deletedIds Combinations the save deletes.
     *
     * @return array<int, array{posted: ?string, baseline: ?string}> An empty figure counts as not posted.
     *
     * @since  2.0.0
     */
    private static function gridStockEdits(int $itemId, array $existing, array $payload, array $deletedIds): array
    {
        $edits = [];
        $rendered = null;

        foreach ($payload as $combinationId => $row) {
            $combinationId = (int) $combinationId;
            $row = (array) $row;

            if (!isset($existing[$combinationId]) || \in_array($combinationId, $deletedIds, true)
                || !\array_key_exists('stock', $row)
            ) {
                continue;
            }

            $posted = trim((string) $row['stock']);

            if (\array_key_exists('stock_baseline', $row)) {
                $baseline = trim((string) $row['stock_baseline']);
                $baseline = $baseline === '' ? null : $baseline;
            } else {
                $rendered ??= self::gridRenderedFigures(itemId: $itemId);
                $baseline = $rendered[$combinationId] ?? InventoryAvailabilityService::formatQuantity(value: 0.0);
            }

            $edits[$combinationId] = [
                'posted' => $posted === '' ? null : $posted,
                'baseline' => $baseline,
            ];
        }

        return $edits;
    }

    /**
     * The figure the grid renders in each combination's stock cell now: the physical quantity at the location its one
     * figure edits; where one figure cannot hold the combination's stock (it is held at several locations), the total,
     * which no figure posted for the cell can be applied to. A combination with no stock record renders 0 and is not
     * listed.
     *
     * @param int $itemId The item.
     *
     * @return array<int, string> The formatted figures by combination id.
     *
     * @since  3.0.0
     */
    private static function gridRenderedFigures(int $itemId): array
    {
        $enabledLocationIds = LocationPolicy::enabledIds(db: Factory::getContainer()->get('DatabaseDriver'));
        $figures = [];

        foreach (self::combinationStockByLocation(itemId: $itemId) as $combinationId => $unitRows) {
            $locationId = self::gridStockLocation(unitRows: $unitRows, enabledLocationIds: $enabledLocationIds);
            $figures[$combinationId] = InventoryAvailabilityService::formatQuantity(
                value: $locationId !== null ? (float) ($unitRows[$locationId]['physical'] ?? 0.0) : array_sum(array_column($unitRows, 'physical')),
            );
        }

        return $figures;
    }

    /**
     * Write the grid's price cell of one combination: its single any-context
     * price row, a full price ('price', shown as Set) or a +/-/% adjustment of
     * the item price ('adjust'). A combination with two or more price rows, or
     * with one row bound to a context, a quantity range or a publish window,
     * is the Studio's: the grid never writes it and never adds a row beside it.
     *
     * Only what the operator changed on the page is written
     * ({@see self::quickCellChanges()}): a cell posted back as it was
     * rendered costs no read and no statement, even when the Studio has saved
     * the row since the page was opened. The statement names only the grid
     * columns the change moves ({@see self::quickRowPlan()}). The grid never
     * writes a row's custom discount, its Enabled state, its context, quantity
     * range or publish window: the Studio owns those.
     *
     * An edit that would take a custom discount with it is refused: switching
     * a full price that carries one to an adjustment, or clearing its price.
     * The custom discount is switched off in the variant's Edit window first.
     * The variant's rows are read under a lock that holds until the grid save
     * commits, so a save of the same variant in its Edit window waits for the
     * grid and never lands between the grid's read and its write.
     *
     * @param int $itemId The owning item id.
     * @param int $combinationId The combination id.
     * @param array $quick The posted cell: mode (price|adjust), operation (+|-|%|-%), value, target (start|final).
     * @param array|null $baseline The same fields as the page rendered them; null when none was posted.
     *
     *
     * @throws RuntimeException When the edit would remove a custom discount.
     *
     * @since  2.0.0
     */
    protected static function upsertQuickRow(int $itemId, int $combinationId, array $quick, ?array $baseline): void
    {
        $changes = self::quickCellChanges(quick: $quick, baseline: $baseline);

        if ($changes === []) {
            return;
        }

        $plan = self::quickRowPlan(
            rows:    self::variantPriceRows(combinationIds: [$combinationId], lock: true)[$combinationId] ?? [],
            quick:   $quick,
            changes: $changes,
        );

        if ($plan['action'] === 'refuse') {
            throw new RuntimeException(self::keepsDiscountText(
                label: self::combinationLabels(itemId: $itemId)[$combinationId] ?? ('#' . $combinationId),
            ));
        }

        if ($plan['action'] === 'invalid') {
            throw new RuntimeException(self::invalidPriceText(
                label: self::combinationLabels(itemId: $itemId)[$combinationId] ?? ('#' . $combinationId),
                value: (string) ($quick['value'] ?? ''),
            ));
        }

        if ($plan['action'] === 'none') {
            return;
        }

        // The rows change here: the pricing of this process reads them again.
        PriceDataLoader::forgetLoaded();
        $db = Factory::getContainer()->get('DatabaseDriver');

        if ($plan['action'] === 'insert') {
            $price = (object) array_merge([
                'item_id' => $itemId,
                'combination_id' => $combinationId,
                'override_value' => null,
                'currency_id' => 0,
                'country_id' => 0,
                'usergroup_id' => 0,
                'user_id' => 0,
                'quantity_start' => null,
                'quantity_end' => null,
                'publish_up' => null,
                'publish_down' => null,
                'state' => 1,
            ], $plan['set']);
            $db->insertObject('#__alfa_items_prices', $price);

            return;
        }

        $query = $plan['action'] === 'delete'
            ? $db->getQuery(true)->delete($db->qn('#__alfa_items_prices'))
            : $db->getQuery(true)->update($db->qn('#__alfa_items_prices'));

        foreach ($plan['set'] as $column => $value) {
            $query->set($db->qn($column) . ' = ' . ($value === null ? 'NULL' : $db->quote($value)));
        }

        $query->where($db->qn('id') . ' = ' . $plan['rowId']);
        $db->setQuery($query)->execute();
    }

    /**
     * The fields of a grid price cell the operator changed on the page: each
     * posted field compared with the value the cell was rendered with. The
     * operation and the net/gross target count only for an adjustment, the
     * cell's only mode that shows them. A value is compared as a number, so a
     * price retyped as its own Final ("100.00000000") is no change. A field the
     * page did not render a value for counts as changed: the payload states it.
     *
     * @param array $quick The posted cell (mode, operation, value, target); empty for a cell the grid locks.
     * @param array|null $baseline The cell as rendered; null when none was posted.
     *
     * @return string[] The changed fields among mode, value, operation, target.
     *
     * @since  2.0.0
     */
    private static function quickCellChanges(array $quick, ?array $baseline): array
    {
        if ($quick === []) {
            return [];
        }

        $baseline ??= [];
        $posted = self::quickCell(cell: $quick);
        $rendered = self::quickCell(cell: $baseline);
        $fields = $posted['mode'] === 'adjust' ? ['mode', 'value', 'operation', 'target'] : ['mode', 'value'];
        $changes = [];

        foreach ($fields as $field) {
            $same = \array_key_exists($field, $baseline) && ($field === 'value'
                ? self::sameQuickValue(a: $posted['value'], b: $rendered['value'])
                : $posted[$field] === $rendered[$field]);

            if (!$same) {
                $changes[] = $field;
            }
        }

        return $changes;
    }

    /**
     * What a changed grid price cell asks of the combination's price rows. One
     * rule for the save and for the refusals the item form checks first.
     *
     * - Two or more rows, or one row bound to a context, a quantity range or a
     *   publish window: nothing (the Studio's).
     * - The value cleared on the page: the any-context row is deleted; refused
     *   when it carries a custom discount.
     * - No row and a price typed on the page: the cell is inserted, enabled.
     * - A row in the other mode: it is set to the cell's mode with the cell's
     *   amounts, which mean something else in the other mode. To an
     *   adjustment it is refused when the row carries a custom discount; to a
     *   full price the operation is cleared and override_type is 'start' again
     *   (an adjustment holds no custom discount; the column held its target).
     * - A row in the same mode: each changed field whose stored value differs.
     *
     * A custom discount is a non-NULL override_value.
     *
     * @param array $rows Every price row of the combination (assoc rows, by id).
     * @param array $quick The posted cell.
     * @param string[] $changes {@see self::quickCellChanges()}.
     *
     * @return array{action: string, rowId: int, set: array<string, mixed>}
     *                                                                      action: none, insert, update, delete, refuse or invalid (the typed
     *                                                                      figure is not one the column stores); set: column => value.
     *
     * @since  2.0.0
     */
    private static function quickRowPlan(array $rows, array $quick, array $changes): array
    {
        $none = ['action' => 'none', 'rowId' => 0, 'set' => []];
        $row = \count($rows) === 1 ? reset($rows) : null;

        if ($changes === [] || \count($rows) >= 2 || ($row !== null && !self::isAnyContextPriceRow(row: $row))) {
            return $none;
        }

        $cell = self::quickCell(cell: $quick);
        $hasDiscount = $row !== null && $row['override_value'] !== null;
        $rowId = $row === null ? 0 : (int) $row['id'];

        // The typed figure as the DECIMAL(24,8) column stores it, on its digits, never through a float: a value
        // that is not a number, or is finer or larger than the column holds, is refused.
        try {
            $value = $cell['value'] === '' ? null : StoredDecimal::ofTyped($cell['value']);
        } catch (InvalidArgumentException) {
            return ['action' => 'invalid', 'rowId' => $rowId, 'set' => []];
        }

        $wants = [
            'mode' => $cell['mode'],
            'operation' => $cell['mode'] === 'adjust' ? $cell['operation'] : null,
            'value' => $value,
            'override_type' => $cell['mode'] === 'adjust' ? $cell['target'] : 'start',
        ];

        if ($cell['value'] === '') {
            if ($row === null || !\in_array('value', $changes, true)) {
                return $none;
            }

            return $hasDiscount
                ? ['action' => 'refuse', 'rowId' => $rowId, 'set' => []]
                : ['action' => 'delete', 'rowId' => $rowId, 'set' => []];
        }

        if ($row === null) {
            return \in_array('value', $changes, true)
                ? ['action' => 'insert', 'rowId' => 0, 'set' => $wants]
                : $none;
        }

        $storedMode = (string) $row['mode'] === 'adjust' ? 'adjust' : 'price';

        if ($storedMode !== $cell['mode']) {
            if ($cell['mode'] === 'adjust' && $hasDiscount) {
                return ['action' => 'refuse', 'rowId' => $rowId, 'set' => []];
            }

            $columns = array_keys($wants);
        } else {
            $columns = [];

            foreach (['value' => 'value', 'operation' => 'operation', 'target' => 'override_type'] as $field => $column) {
                if (\in_array($field, $changes, true)) {
                    $columns[] = $column;
                }
            }
        }

        $set = [];

        foreach ($columns as $column) {
            $stored = $row[$column];
            $same = match ($column) {
                'value' => $stored !== null && $wants['value'] !== null && ExactAmount::ofNumber((string) $stored)->compare(ExactAmount::of($wants['value'])) === 0,
                'operation' => ($stored ?? ($storedMode === 'adjust' ? '+' : null)) === $wants['operation'],
                default => $stored === $wants[$column],
            };

            if (!$same) {
                $set[$column] = $wants[$column];
            }
        }

        if ($set === []) {
            return $none;
        }

        return ['action' => 'update', 'rowId' => $rowId, 'set' => $set];
    }

    /**
     * A grid price cell's fields, read the way the grid renders and posts them.
     *
     * @param array $cell mode, operation, value, target as posted or rendered.
     *
     * @return array{mode: string, operation: string, value: string, target: string}
     *
     * @since  2.0.0
     */
    private static function quickCell(array $cell): array
    {
        return [
            'mode' => (string) ($cell['mode'] ?? 'adjust') === 'price' ? 'price' : 'adjust',
            'operation' => \in_array($cell['operation'] ?? '', ['+', '-', '%', '-%'], true) ? (string) $cell['operation'] : '+',
            'value' => trim((string) ($cell['value'] ?? '')),
            'target' => \in_array($cell['target'] ?? '', ['start', 'final'], true) ? (string) $cell['target'] : 'start',
        ];
    }

    /**
     * Whether two typed prices are the same price: both empty, or the same number.
     *
     * @param string $a A price as typed or rendered.
     * @param string $b Another.
     *
     *
     * @since  2.0.0
     */
    private static function sameQuickValue(string $a, string $b): bool
    {
        if ($a === '' || $b === '' || !is_numeric($a) || !is_numeric($b)) {
            return $a === $b;
        }

        // Compared exactly, on the digits.
        try {
            return ExactAmount::ofNumber($a)->compare(ExactAmount::ofNumber($b)) === 0;
        } catch (InvalidArgumentException) {
            return $a === $b;
        }
    }

    /**
     * Whether a price row applies in any context: no currency, place, group or
     * customer, no quantity range and no publish window.
     *
     * @param array $row A price row.
     *
     *
     * @since  2.0.0
     */
    private static function isAnyContextPriceRow(array $row): bool
    {
        foreach (['currency_id', 'country_id', 'usergroup_id', 'user_id'] as $column) {
            if ((int) ($row[$column] ?? 0) !== 0) {
                return false;
            }
        }

        foreach (['quantity_start', 'quantity_end', 'publish_up', 'publish_down'] as $column) {
            if (($row[$column] ?? null) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every price row of these combinations, in one read. Locked, the rows (and
     * the room for a new one) stay locked until the caller's transaction ends:
     * another save of the same variants waits for it.
     *
     * @param int[] $combinationIds The combinations.
     * @param bool $lock Read them FOR UPDATE, inside the caller's transaction.
     *
     * @return array<int, list<array>> combination_id => its rows, by id.
     *
     * @since  2.0.0
     */
    private static function variantPriceRows(array $combinationIds, bool $lock): array
    {
        $combinationIds = array_values(array_filter(array_map('intval', $combinationIds), static fn (int $id): bool => $id > 0));

        if ($combinationIds === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $rows = [];

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->qn(array_merge(['combination_id'], self::PRICE_ROW_COLUMNS)))
                ->from($db->qn('#__alfa_items_prices'))
                ->where($db->qn('combination_id') . ' IN (' . implode(',', $combinationIds) . ')')
                ->order($db->qn('id') . ' ASC') . ($lock ? ' FOR UPDATE' : ''),
        )->loadAssocList() ?: [] as $row) {
            $rows[(int) $row['combination_id']][] = $row;
        }

        return $rows;
    }

    /**
     * The state of a variant's price rows as one digest: every row's id and
     * stored columns, in id order. The Edit window posts the digest of the rows
     * it rendered, and its save compares it with the rows stored at that moment.
     *
     * @param array $rows The variant's price rows, as read from the table.
     *
     *
     * @since  2.0.0
     */
    public static function priceRowsState(array $rows): string
    {
        $state = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $state[(int) ($row['id'] ?? 0)] = array_map(
                static fn (string $column): ?string => isset($row[$column]) ? (string) $row[$column] : null,
                self::PRICE_ROW_COLUMNS,
            );
        }

        ksort($state);

        return md5(json_encode($state));
    }

    /**
     * The refusal of a grid edit that would remove a variant's custom discount.
     *
     * @param string $label The variant's grid label.
     *
     * @return string Translated, the label escaped for the message markup.
     *
     * @since  2.0.0
     */
    private static function keepsDiscountText(string $label): string
    {
        return Text::sprintf('COM_ALFA_COMBI_QUICK_KEEPS_DISCOUNT', self::escapedText(text: $label));
    }

    /**
     * The refusal of a grid price cell whose figure the price column cannot store: the combination and what was
     * typed, in the operator's words.
     *
     * @param string $label The combination's label.
     * @param string $value What was typed.
     *
     * @since  3.0.0
     */
    private static function invalidPriceText(string $label, string $value): string
    {
        return Text::sprintf('COM_ALFA_COMBI_QUICK_PRICE_INVALID', self::escapedText(text: $label), self::escapedText(text: $value));
    }

    /**
     * Persist ONE combination's Studio payload atomically; the popup's own
     * save: identity (gtin/mpn), logistics overrides (blank = inherit),
     * sparse translatable texts and the price editor rows. The gallery is
     * saved separately by the controller through MediaHelper (origin
     * 'combination').
     *
     * When the posted stock-tracking override changes whether the combination
     * tracks stock, the inventory service writes that override inside this
     * save's transaction, with the opening stock when tracking goes on
     * ({@see self::studioStockPlan()} builds the openings and every knowable
     * refusal beforehand); the combination row write then leaves the override
     * alone. A refused switch throws its merchant-readable text and nothing of
     * the save is kept; a failure later in the save rolls the switch back too.
     * An override that changes no unit's tracking is an ordinary column write.
     * Whichever it is, a posted override is decided under the inventory
     * service's locks, taken first in the transaction, so a concurrent switch
     * of the item's own tracking cannot change the answer before the write.
     * {@see self::lastTrackingChange()} reports what the switch did.
     *
     * Quantity rules are exact decimals, judged before anything is written
     * ({@see self::changedQuantityRules()}): a refused set throws its text
     * naming the combination. Only a rule the save changes is written, so a
     * stored set the save leaves alone is never rewritten. When the save
     * changes a quantity rule, the backorder action or the safety stock, the
     * inventory service records the sale-rule edit inside the same transaction,
     * which moves the inventory version that cached listings are keyed on.
     *
     * @param int $itemId The owning item id.
     * @param int $combinationId The combination id.
     * @param array $row jform[combinations][<id>] from the popup.
     * @param array $priceRows jform[combination_prices][<id>] from the popup.
     * @param array|null $openingTargets location_id => opening quantity, used when
     *                                   tracking goes on; null when none were given.
     *
     * @return bool False when the combination is not a current combination of
     *              the item (another item's, deleted, or archived); nothing is saved.
     *
     * The window posts the state it rendered the variant's price rows in
     * ($row['price_rows_rendered'], {@see self::priceRowsState()}). When the rows
     * stored now differ from it, they were changed elsewhere since: the save is
     * refused and nothing of it is written. A save that posts no rendered state
     * (a programmatic caller) states its rows as they are.
     *
     * @throws RuntimeException When the quantity rules, a weight, a size or a stock figure, or the stock-tracking
     *                          switch are refused, or the price rows were changed elsewhere since the window
     *                          rendered them.
     *
     * @since  2.0.0
     */
    public static function saveSingleCombination(int $itemId, int $combinationId, array $row, array $priceRows, ?array $openingTargets): bool
    {
        self::$lastTrackingChange = null;

        $db = Factory::getContainer()->get('DatabaseDriver');
        $existing = self::loadCombinationRows(itemId: $itemId);

        if (!isset($existing[$combinationId])) {
            return false;
        }

        // The SKUs the product's units hold before the save: one they keep is never refused for it.
        $skusBefore = SkuIndex::skusOf(itemId: $itemId);

        // Quantity rules are judged before anything is written; a refusal throws.
        $changedRules = self::changedQuantityRules(
            itemId: $itemId,
            combinationId: $combinationId,
            stored: $existing[$combinationId],
            row: $row,
        );

        // So is every number of its own.
        foreach ($row as $column => $value) {
            $refusal = self::overrideRefusal(column: (string) $column, value: $value);

            if ($refusal !== null) {
                throw new RuntimeException(Text::sprintf(
                    'COM_ALFA_COMBI_VALUE_REFUSED',
                    self::escapedText(text: InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId)),
                    (string) (self::getCombinationOverrideDescriptors()[$column]->label ?? $column),
                    self::escapedText(text: $refusal),
                ));
            }
        }

        // stock/available_quantity are inventory PROJECTIONS, written
        // only by InventoryService, never here.
        $update = (object) [
            'id' => $combinationId,
            'modified_by' => (int) Factory::getApplication()->getIdentity()?->id,
        ];

        // The identifiers the write sends: one it leaves out keeps its stored value (the variant window always posts
        // all three; a REST PATCH or a service change sends only what changes). Clearing one sends ''.
        foreach (['sku', 'gtin', 'mpn'] as $column) {
            if (\array_key_exists($column, $row)) {
                $update->{$column} = $column === 'sku' ? trim((string) $row[$column]) : (string) $row[$column];
            }
        }

        // Every scalar override, cast by the ONE registry the editor renders from:
        // no parallel column list to fall out of step with it.
        foreach (self::COMBINATION_OVERRIDE_CASTS as $column => $cast) {
            // ABSENT, not empty: a control the editor did not draw (a virtual
            // product has no dimension overrides) must leave its column alone.
            // Clearing one posts '' and is still a submitted decision.
            if (!\array_key_exists($column, $row)) {
                continue;
            }

            // A quantity rule the save does not change keeps its stored value as it is.
            if ($cast === self::CAST_QUANTITY_RULE && !\array_key_exists($column, $changedRules)) {
                continue;
            }

            $update->{$column} = self::castCombinationOverride(cast: $cast, value: $row[$column]);
        }

        $saleRulesChanged = $changedRules !== []
            || self::saleOverridesChanged(stored: $existing[$combinationId], update: $update);

        // "Atomically" per the contract: the combination row, its translations, and
        // its price rows are three multi-table writes: a failure mid-way must not
        // leave a combination whose translations or prices are half-updated. The
        // called helpers resolve the same shared driver, so one transaction covers all.
        // The variant language tables are made BEFORE it opens: DDL commits implicitly.
        self::ensureCombinationLangSchema();

        $trackingChange = null;
        $inventory = new InventoryService();

        $db->transactionStart(true);

        try {
            $tracking = null;

            // A posted stock-tracking override is judged on what is stored now,
            // under locks: the item's stock records first, the inventory
            // service's lock order, then its combination rows and the item row.
            // A switch of the item's own tracking waits for this save instead of
            // landing between the decision and the write.
            if (\array_key_exists('manage_stock', $row)) {
                $inventory->lockItemStock(itemId: $itemId);
                $tracking = self::studioTracking(itemId: $itemId, combinationId: $combinationId, row: $row, lock: true);

                // Deleted or archived before its lock was taken: nothing is saved.
                if ($tracking === null) {
                    TransactionState::rollBackLevel(db: $db, failure: new RuntimeException('The combination is gone or archived.'));

                    return false;
                }
            }

            // The window's price rows must still be the rows it rendered: changed
            // since in another window, in the grid or by another operator, they are
            // not written over. Read under a lock, after the inventory's, so no
            // other save changes them before this one commits.
            if (\is_string($row['price_rows_rendered'] ?? null)) {
                $storedRows = self::variantPriceRows(combinationIds: [$combinationId], lock: true)[$combinationId] ?? [];

                if (self::priceRowsState(rows: $storedRows) !== $row['price_rows_rendered']) {
                    throw new RuntimeException(Text::sprintf(
                        'COM_ALFA_COMBI_STUDIO_CHANGED_ELSEWHERE',
                        self::escapedText(text: self::combinationLabels(itemId: $itemId)[$combinationId] ?? ('#' . $combinationId)),
                    ));
                }
            }

            if ($tracking !== null && $tracking['transition'] !== null) {
                unset($update->manage_stock);

                try {
                    $trackingChange = $inventory->changeTracking(
                        itemId: $itemId,
                        combinationId: $combinationId,
                        value: $tracking['value'],
                        openingTargets: $tracking['transition'] === 'on' ? $openingTargets : null,
                        context: InventoryContext::ambient(),
                    );
                } catch (InventoryTrackingException | InventoryProjectionMismatchException | InventoryIntegrityException | InventoryReservedFloorException $e) {
                    throw new RuntimeException(
                        self::trackingRefusalText(
                            itemId: $itemId,
                            combinationId: $combinationId,
                            refusal: $e,
                        ),
                        0,
                        $e,
                    );
                }
            }

            $db->updateObject('#__alfa_item_combinations', $update, 'id', true);

            // A changed sale rule changes which quantities sell: the inventory
            // version moves with it, so cached listings are rebuilt.
            if ($saleRulesChanged) {
                $inventory->recordSaleRules(itemId: $itemId, context: InventoryContext::ambient());
            }

            self::saveCombinationTranslations(combinationId: $combinationId, row: $row);

            // The variant's own shipping and payment lists, each when the window posted its choice: as the product
            // (no row), every method (the wildcard row) or the chosen methods. A write that does not post a kind's
            // choice leaves its list as it is.
            foreach (MethodKind::cases() as $kind) {
                if (!\array_key_exists($kind->scopeName(), $row)) {
                    continue;
                }

                $methodsRefusal = ItemMethods::choiceRefusal(
                    db: $db,
                    kind: $kind,
                    choice: (string) $row[$kind->scopeName()],
                    ids: $row[$kind->listName()] ?? [],
                    held: ItemMethods::forItems($db, $kind, [$itemId])[$itemId]->combinations[$combinationId] ?? [],
                );

                if ($methodsRefusal !== null) {
                    throw new RuntimeException($methodsRefusal);
                }

                ItemMethods::replace(
                    db:            $db,
                    kind:          $kind,
                    itemId:        $itemId,
                    combinationId: $combinationId,
                    methodIds:     ItemMethods::posted(kind: $kind, choice: (string) $row[$kind->scopeName()], ids: $row[$kind->listName()] ?? [], combination: true),
                );
            }

            self::syncCombinationPrices(itemId: $itemId, combinationId: $combinationId, rows: $priceRows);

            // The combination's prices and its sale rules are its product's: recorded in this transaction, for the
            // REST API's filter[changed_since].
            CommerceChange::mark(db: $db, itemIds: [$itemId]);

            // The variant's SKU in the registry: one another unit holds refuses the save.
            SkuIndex::keep(itemId: $itemId, before: $skusBefore);

            // What the inventory service announces for this save waits for this commit.
            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);
            throw $e;
        }

        self::$lastTrackingChange = $trackingChange;

        return true;
    }

    /**
     * The merchant-readable text of a refused stock-tracking switch, as markup
     * (the inventory service's own sentence escaped).
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param Throwable $refusal The inventory service's refusal.
     *
     * @return string Translated text.
     *
     * @since  2.0.0
     */
    private static function trackingRefusalText(int $itemId, int $combinationId, Throwable $refusal): string
    {
        if ($refusal instanceof InventoryProjectionMismatchException) {
            return Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE');
        }

        // The inventory service's own sentence: it tells a held unit, which has
        // stock records, from one whose figures have none behind them. It is
        // shown as markup, so it is escaped here, once.
        if ($refusal instanceof InventoryIntegrityException) {
            return self::escapedText(text: $refusal->operatorMessage());
        }

        // An opening below what open orders reserve: the service's own sentence, escaped once.
        if ($refusal instanceof InventoryReservedFloorException) {
            return self::escapedText(text: $refusal->operatorMessage());
        }

        if ($refusal instanceof InventoryTrackingException) {
            switch ($refusal->reason) {
                case InventoryTrackingException::RESERVED:
                    return Text::sprintf('COM_ALFA_INVENTORY_TRACKING_OFF_RESERVED', $refusal->count);

                case InventoryTrackingException::OPEN_LINES:
                    // Open order lines still rely on the combination: the inventory
                    // service's own sentence, which carries two counts and no name.
                    return InventoryTrackingException::openLinesText(lines: $refusal->count, orders: $refusal->orders);

                case InventoryTrackingException::OPENING_REQUIRED:
                    return Text::_('COM_ALFA_INVENTORY_TRACKING_OPENING_REQUIRED');

                case InventoryTrackingException::VARIANTS_INHERIT:
                    return Text::sprintf('COM_ALFA_ITEM_TRACKING_ON_VARIANTS_INHERIT', $refusal->count);

                case InventoryTrackingException::TARGET:
                    // The refused opening, named the way the pre-save check names it.
                    $texts = self::targetProblemTexts(
                        itemId: $itemId,
                        combinationId: $combinationId,
                        problems: [['location_id' => (int) $refusal->locationId, 'code' => (string) $refusal->targetCode]],
                    );

                    if ($texts !== []) {
                        return implode(' ', $texts);
                    }
            }
        }

        return ErrorText::of($refusal);
    }

    /**
     * SPARSE translatable overrides, on two axes.
     *
     * Per LANGUAGE: a row exists only when something is overridden, and a row
     * left entirely blank is deleted. Cleared values store as '' rather than
     * NULL: the aux schema types a short field as VARCHAR NOT NULL DEFAULT ''
     * and only the LONGTEXT ones as NULL (MultilingualHelper::columnTypeForField),
     * so '' is the one empty marker every column accepts. Readers agree: the
     * frontend overlay treats '' and NULL alike (`($t[$f] ?? '') !== ''`).
     *
     * Per COLUMN: only the columns the payload actually carries are written.
     * The Studio posts all of them, the grid's name quick-edit posts `name`
     * alone, and a column the editor never drew must keep its stored value.
     * A wholesale delete+reinsert here would let a name-only save wipe the
     * descriptions and stock messages typed in the Studio.
     *
     * @param int $combinationId The combination id.
     * @param array $row The combination payload (name_<lang>, short_desc_<lang> keys).
     *
     *
     * @since  2.0.0
     */
    protected static function saveCombinationTranslations(int $combinationId, array $row): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $fields = self::combinationTranslatableFields();

        self::ensureCombinationLangSchema();

        foreach (self::contentLanguageKeys() as $langSuffix) {
            // ABSENT, not empty: a control the editor never drew leaves its
            // column alone. Clearing one posts '' and is still a decision.
            $posted = [];

            foreach ($fields as $field) {
                $key = $field . '_' . $langSuffix;

                if (\array_key_exists($key, $row)) {
                    $value = trim((string) $row[$key]);

                    // `name` is filter="safehtml" on the item form, but nothing
                    // cleans it here: the payload arrives nested under
                    // combinations[<id>], which mergeValidatedFormData copies
                    // verbatim (it only cleans top-level scalars). This override
                    // REPLACES the product title on the storefront, so it gets
                    // the same cleaning its item-level twin does.
                    if ($field === 'name' && $value !== '') {
                        $value = InputFilter::getInstance(
                            [],
                            [],
                            InputFilter::ONLY_BLOCK_DEFINED_TAGS,
                            InputFilter::ONLY_BLOCK_DEFINED_ATTRIBUTES,
                        )->clean($value, 'html');
                    }

                    $posted[$field] = $value;
                }
            }

            if (!$posted) {
                continue;
            }

            $table = $db->qn('#__alfa_item_combinations_' . $langSuffix);

            // Upsert the posted columns only: id_item_combination is the aux
            // table's PRIMARY KEY, so ON DUPLICATE KEY UPDATE touches nothing
            // else (same shape as MultilingualHelper::upsertLangRow).
            $columns = [$db->qn('id_item_combination')];
            $values = [(string) $combinationId];
            $updates = [];

            foreach ($posted as $field => $value) {
                $columns[] = $db->qn($field);
                $values[] = $db->q($value);
                $updates[] = $db->qn($field) . ' = VALUES(' . $db->qn($field) . ')';
            }

            $db->setQuery(
                'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ')'
                . ' VALUES (' . implode(', ', $values) . ')'
                . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates),
            )->execute();

            // Clearing the last override leaves a blank row, which the grid would
            // still count as a text-override chip; drop it, keeping the "row
            // exists only when overridden" contract. Both empty markers are
            // matched: pre-existing rows hold NULL in the LONGTEXT columns.
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($table)
                    ->where($db->qn('id_item_combination') . ' = ' . $combinationId)
                    ->where(array_map(
                        static fn ($field) => '(' . $db->qn($field) . ' IS NULL OR ' . $db->qn($field) . " = '')",
                        $fields,
                    )),
            )->execute();
        }
    }

    /**
     * Idempotent aux-table creation for the combination text overrides:
     * combinations have no form XML for the schema scan to discover, so the
     * fields are declared here.
     *
     * Once per request: the probe costs an information_schema query per content
     * language, and the grid save reaches the writer once per variant row.
     *
     * DDL commits implicitly, so it runs before any transaction: the variant
     * saves call it before they open theirs, and the item save before it opens
     * the one its grid edits run in.
     *
     * @since  2.0.0
     */
    public static function ensureCombinationLangSchema(): void
    {
        static $ensured = false;

        if ($ensured) {
            return;
        }

        MultilingualHelper::ensureLangSchema(
            tableName:         '#__alfa_item_combinations',
            primaryColumnName: 'id_item_combination',
            fields:            self::combinationTranslatableFields(),
        );

        $ensured = true;
    }

    /**
     * The per-language `name` overrides stored for an item's variants, keyed
     * [combinationId][langSuffix]; one query per content language.
     *
     * Read once per grid save so the row loop can skip untouched names: a
     * hundred-variant product must not pay an upsert per row per language for
     * names nobody edited.
     *
     * @param int $itemId The owning item.
     *
     * @return array<int, array<string, string>>
     *
     * @since  2.0.0
     */
    private static function loadCombinationNames(int $itemId): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $names = [];

        foreach (self::contentLanguageKeys() as $langSuffix) {
            try {
                $db->setQuery(
                    $db->getQuery(true)
                        ->select([$db->qn('t.id_item_combination'), $db->qn('t.name')])
                        ->from($db->qn('#__alfa_item_combinations_' . $langSuffix, 't'))
                        ->join(
                            'INNER',
                            $db->qn('#__alfa_item_combinations', 'c') . ' ON c.id = t.id_item_combination',
                        )
                        ->where($db->qn('c.item_id') . ' = ' . $itemId),
                );

                foreach ($db->loadObjectList() ?: [] as $nameRow) {
                    $names[(int) $nameRow->id_item_combination][$langSuffix] = (string) $nameRow->name;
                }
            } catch (Throwable $e) {
                // Aux table pending creation: nothing is overridden yet.
            }
        }

        return $names;
    }

    /**
     * Persist the combination's price editor rows; ONE table for everything:
     * #__alfa_items_prices, where mode='price' rows are full independent
     * prices and mode='adjust' rows are +/-/% deltas on the computed item
     * price. Both kinds carry the complete dimension set (currency, country,
     * group, user, quantity tiers, schedule). Synced by id within the
     * combination scope.
     *
     * @param int $itemId The owning item id.
     * @param int $combinationId The combination id.
     * @param array $rows Editor rows ({_mode, ...}).
     *
     *
     * @since  2.0.0
     */
    protected static function syncCombinationPrices(int $itemId, int $combinationId, array $rows): void
    {
        // A price row of a deleted place is never widened to every place: the grid edits are refused.
        $widened = PriceRowPlaces::widenedFromDeleted(itemId: $itemId, combinationId: $combinationId, rows: $rows);

        if ($widened !== []) {
            throw new RuntimeException(PriceRowPlaces::refusal(widened: $widened));
        }

        // The rows change here: the pricing of this process reads them again.
        PriceDataLoader::forgetLoaded();
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery(
            $db->getQuery(true)
                ->select($db->qn('id'))
                ->from($db->qn('#__alfa_items_prices'))
                ->where($db->qn('combination_id') . ' = ' . $combinationId),
        );
        $existingIds = array_map('intval', $db->loadColumn() ?: []);

        $incomingIds = array_values(array_filter(array_map(
            static fn ($row) => (int) (((array) $row)['id'] ?? 0),
            $rows,
        )));

        $obsolete = array_diff($existingIds, $incomingIds);

        if ($obsolete) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->qn('#__alfa_items_prices'))
                    ->whereIn($db->qn('id'), $obsolete),
            );
            $db->execute();
        }

        $toSqlDate = static function ($value) {
            $value = trim((string) ($value ?? ''));

            if ($value === '') {
                return null;
            }

            try {
                return Factory::getDate($value)->toSql();
            } catch (Throwable $e) {
                return null;
            }
        };

        foreach ($rows as $row) {
            $row = (array) $row;

            if (trim((string) ($row['value'] ?? '')) === '') {
                continue;
            }

            $mode = ((string) ($row['_mode'] ?? 'price') === 'adjust') ? 'adjust' : 'price';
            $operation = (string) ($row['operation'] ?? '+');

            $price = (object) [
                'id' => (int) ($row['id'] ?? 0),
                'item_id' => $itemId,
                'combination_id' => $combinationId,
                'mode' => $mode,
                'operation' => ($mode === 'adjust' && in_array($operation, ['+', '-', '%', '-%'], true)) ? $operation : null,
                // Exact decimal text for the DECIMAL(24,8) columns, never through a float.
                'value' => StoredDecimal::ofTyped($row['value']),
                'override_value' => $mode === 'price' ? StoredDecimal::ofTyped($row['override_value'] ?? null) : null,
                // For an adjust, override_type carries the net/gross target (a
                // separate POST key); for a price it carries the override pin.
                'override_type' => $mode === 'adjust'
                    ? (in_array($row['adjust_target'] ?? '', ['start', 'final'], true) ? $row['adjust_target'] : 'start')
                    : (in_array($row['override_type'] ?? '', ['start', 'final'], true) ? $row['override_type'] : 'start'),
                'currency_id' => (int) ($row['currency_id'] ?? 0),
                'country_id' => (int) ($row['country_id'] ?? 0),
                'usergroup_id' => (int) ($row['usergroup_id'] ?? 0),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'quantity_start' => (trim((string) ($row['quantity_start'] ?? '')) === '') ? null : (float) $row['quantity_start'],
                'quantity_end' => (trim((string) ($row['quantity_end'] ?? '')) === '') ? null : (float) $row['quantity_end'],
                'publish_up' => $toSqlDate($row['publish_up'] ?? ''),
                'publish_down' => $toSqlDate($row['publish_down'] ?? ''),
                'state' => ((string) ($row['price_status'] ?? '1') === '1') ? 1 : 0,
            ];

            if ($price->id > 0 && in_array($price->id, $existingIds, true)) {
                $db->updateObject('#__alfa_items_prices', $price, 'id', true);
            } else {
                $price->id = 0;
                $db->insertObject('#__alfa_items_prices', $price);
            }
        }
    }

    /**
     * The item's current combination rows keyed by id. Archived rows (kept only
     * as the stock identity of order history) are not part of the catalogue and
     * never reach the grid, the Studio, the save or the generator.
     *
     * @param int $itemId The item id.
     * @param int|null $limit Only the first so many; null for every one.
     *
     * @return array<int, object>
     *
     * @since  2.0.0
     */
    protected static function loadCombinationRows(int $itemId, ?int $limit = null): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->qn('#__alfa_item_combinations'))
                ->where($db->qn('item_id') . ' = ' . $itemId)
                ->where(CombinationState::currentSql(column: $db->qn('state')))
                ->order($db->qn('ordering') . ' ASC, ' . $db->qn('id') . ' ASC'),
            0,
            max(0, (int) $limit),
        );

        return $db->loadObjectList('id') ?: [];
    }
}
