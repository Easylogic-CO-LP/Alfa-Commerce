<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\Traits\HasCaptionLabelTrait;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\Service\Pricing\UnsavedItem;
use Alfa\Component\Alfa\Site\Service\Pricing\VariantSelection;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\User\User;
use RuntimeException;
use Throwable;

/**
 * Compact price-matrix editor for #__alfa_items_prices rows.
 *
 * One line per price rule (price / override / scopes / status) with quantity
 * tier and publish window in a per-row expander. Posts the exact shape
 * ItemModel::setPrices() consumes.
 *
 * HTML lives in layouts/prices/{editor,row}.php; behavior/styles in the
 * com_alfa.prices web assets. renderPrices() is public and static so the
 * combinations editor reuses the identical UI for per-variant prices: same
 * table (#__alfa_items_prices, combination_id rows), same look, same logic.
 * In that context $showModify additionally offers per-row Adjust mode
 * (a +/-/% delta routed to the impacts table on save).
 *
 * @since  2.0.0
 */
class AlfapricesField extends FormField
{
    use HasCaptionLabelTrait;

    /**
     * @var string
     */
    public $type = 'Alfaprices';

    /**
     * @var array|null Cached select options shared by every render on the page.
     *
     * @since  2.0.0
     */
    private static $options = null;

    /**
     * @var array|null Every place and currency, read once per request: what a held value is named and marked by.
     *
     * @since  2.2.0
     */
    private static $catalogue = null;

    /**
     * @var array[] Per-(item x row dimensions) engine previews, cached for the request.
     *
     * @since  2.0.0
     */
    private static $previews = [];

    /**
     * @var array<int, int> The item each previewed combination belongs to (0: none), read once a request.
     *
     * @since  3.0.0
     */
    private static array $combinationItems = [];

    /**
     * Render the field input.
     *
     * @return string
     *
     * @since  2.0.0
     */
    protected function getInput()
    {
        $rows = is_array($this->value) ? $this->value : [];
        $itemId = (int) $this->form->getValue('id');

        return self::renderPrices(
            controlBase: $this->name,
            rows: $rows,
            itemId: $itemId,
            storedMemberships: $itemId > 0 ? self::storedMemberships(itemId: $itemId) : null,
            presence: $this->getName($this->fieldname . '_posted'),
        );
    }

    /**
     * The categories (the default one among them) and manufacturers a saved
     * item has stored, as the editor compares them with its form's: ids
     * ascending, comma-separated. The item form shown again after a refused
     * save or a reload holds what was posted, not what is stored, so they are
     * read from the link tables.
     *
     * @param int $itemId The saved item.
     *
     * @return array{categories: string, manufacturers: string, discount_rules: string}
     *
     * @since  2.1.0
     */
    private static function storedMemberships(int $itemId): array
    {
        $ids = static function (array $values): string {
            $ids = array_values(array_unique(array_filter(array_map('intval', $values), static fn (int $id): bool => $id > 0)));
            sort($ids);

            return implode(',', $ids);
        };

        $db = Factory::getContainer()->get('DatabaseDriver');
        $rules = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('discount_rules'))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = ' . $itemId),
        )->loadResult();

        return [
            'categories' => $ids(AlfaHelper::getAssocsFromDb($itemId, '#__alfa_items_categories', 'item_id', 'category_id')),
            'manufacturers' => $ids(AlfaHelper::getAssocsFromDb($itemId, '#__alfa_items_manufacturers', 'item_id', 'manufacturer_id')),
            // The product's own discount rules switch as stored, compared with the form's the same way.
            'discount_rules' => $rules === null ? '1' : (string) (int) $rules,
        ];
    }

    /**
     * Render a price-matrix editor for the given control base.
     *
     * @param string $controlBase POST base, e.g. 'jform[prices]' or 'jform[combination_prices][12]'
     * @param array $rows Existing price rows (assoc arrays or objects).
     * @param bool $showModify Offer the per-row price/adjust mode (combination context).
     * @param int $itemId Item id; enables the live final-price (tax-inclusive) preview.
     * @param array{categories: string, manufacturers: string}|null $storedMemberships The item editor of a saved
     *                                                                                 item: its stored memberships,
     *                                                                                 which the editor compares
     *                                                                                 with its form's.
     * @param int $combinationId The variant whose price rows these are (its Studio); 0 for the product's own. Its rows
     *                           preview under the variant's own discount rules switch.
     * @param string $presence The name of the editor's presence marker, posted with it whatever rows it holds, so a
     *                         save tells an editor emptied of every row (remove them) from a form without the editor
     *                         (keep them); '' for none.
     *
     * @return string HTML
     *
     * @since  2.0.0
     */
    public static function renderPrices(string $controlBase, array $rows, bool $showModify = false, int $itemId = 0, ?array $storedMemberships = null, int $combinationId = 0, string $presence = ''): string
    {
        $app = WebApp::of(Factory::getApplication());

        // A row's User is Joomla's fancy select searching the accounts as typed (AccountSearch, users.search).
        // The field also renders outside the component (the Options screen, a plugin's or a module's form), where
        // the component's asset registry is not read yet.
        $assets = $app->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useStyle('com_alfa.prices')
            ->useScript('com_alfa.prices')
            ->usePreset('choicesjs')
            ->useScript('webcomponent.field-fancy-select');

        Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
        Text::script('JGLOBAL_SELECT_PRESS_TO_SELECT');

        // The live coefficient refresh (prices.js -> item.pricePreview)
        // rebuilds the applied-chips line and hints client-side.
        Text::script('COM_ALFA_PRICES_DISCOUNTED');
        Text::script('COM_ALFA_PRICES_FINAL');
        Text::script('COM_ALFA_PRICES_PRICE');
        Text::script('COM_ALFA_PRICES_SALE_BY_PERCENT');
        Text::script('COM_ALFA_PRICES_SALE_PERCENT_OF');
        Text::script('COM_ALFA_PRICES_RULES_APPLIED');
        Text::script('COM_ALFA_PRICES_SALE_REPLACES_RULES');
        Text::script('COM_ALFA_PRICES_RULES_EXCLUDED');

        $layout = new FileLayout('prices.editor', null, ['component' => 'com_alfa', 'client' => 1]);

        return $layout->render([
            'controlBase' => $controlBase,
            'rows' => array_map(static fn ($row) => (array) $row, array_values($rows)),
            'showModify' => $showModify,
            'options' => self::optionsFor(rows: $rows),
            'itemId' => $itemId,
            'storedMemberships' => $storedMemberships,
            // A variant's editor names the variant and the switch its rows preview under ('' as the product, '1', '0'),
            // which prices.js compares with the choice its Studio holds.
            'variant' => $combinationId > 0 ? [
                'id' => $combinationId,
                'rules' => (string) ((new PriceDataLoader())->combinationDiscountSwitch($combinationId) ?? ''),
            ] : null,
            'preview' => static fn (array $row): array => self::rowPreview(itemId: $itemId, row: $row, combinationId: $combinationId),
            'presence' => $presence,
        ]);
    }

    /**
     * What the shop charges for one unit of a variant, for the visitor an
     * any-context row previews for (previewContext()): the engine's own price,
     * whatever the variant's rows hold (a custom discount, an adjustment, the
     * item's price).
     *
     * @param int $itemId The item id.
     * @param int $combinationId The variant.
     *
     * @return Money|null The price; null when no price applies to the variant at one unit.
     *
     * @since  2.0.0
     */
    public static function chargedPrice(int $itemId, int $combinationId): ?Money
    {
        $result = (new PriceCalculator())->calculate(
            productIds: $itemId,
            quantities: 1,
            context: self::previewContext(row: []),
            selection: new VariantSelection(combinationId: $combinationId),
        );

        return $result->isPriced() ? $result->getPrice() : null;
    }

    /**
     * The item's base NET price as the storefront resolves it for the shopper a
     * price row reaches: the net a combination/option ADJUST applies its delta
     * to, so the editors can preview an adjusted final client-side without a
     * server round-trip per row and invert a typed final against the same figure.
     *
     * It is the engine's own resolution, not a second reading of the table.
     * PriceCalculator::breakdownVariant() with no selection returns the base_net
     * of resolveVariantNet(): the winning row of selectBaseRow() at the row's
     * quantity among the published, in-window item rows its context reaches,
     * with a sale (override_value) standing in for the list value. Context and
     * quantity are the ones rowPreview() prices the same row under, so this base
     * and the tax factor the editors pair it with come from one row set. An
     * empty row is the grid quick edit's any-context row.
     *
     * @param int $itemId The item id.
     * @param array $row The price row values (empty = any context, one unit).
     *
     * @return float The base net price, or 0.0 when none is defined.
     *
     * @since  2.0.0
     */
    public static function baseNet(int $itemId, array $row = []): float
    {
        if ($itemId <= 0) {
            return 0.0;
        }

        return (float) self::baseResolution(itemId: $itemId, row: $row)['base_net'];
    }

    /**
     * The engine's resolution of the item base a price row previews against:
     * the winning base row's net and whether that row carries its own sale,
     * under the row's context and quantity (see baseNet()).
     *
     * @param int $itemId The item id.
     * @param array $row The price row values (empty = any context, one unit).
     * @param PriceDataLoader|null $loader The loader of a product as its item form holds it; null for the stored item.
     *
     * @return array{base_net: float, base_sale: bool, tax_factor: float, lines: array<int, array>}
     *
     * @since  2.0.0
     */
    private static function baseResolution(int $itemId, array $row, ?PriceDataLoader $loader = null): array
    {
        return (new PriceCalculator(loader: $loader))->breakdownVariant(
            itemId: $itemId,
            quantity: self::previewQuantity(row: $row),
            selection: new VariantSelection(),
            context: self::previewContext(row: $row),
        );
    }

    /**
     * The pricing context a price row previews under: the row's own dimensions,
     * with an any-currency row (0) priced in the shop's default currency.
     *
     * Every figure the editors show for such a row is already in that currency:
     * the engine prices a currency-0 context in it and the preview takes its
     * decimals from it. It is also the currency the storefront gives a visitor
     * who has chosen none (PriceContext::fromSession()). Loading only the
     * currency-0 rows instead drops an item priced in the default currency,
     * and its variants were anchored on a base of zero.
     *
     * The shopper is the one the row reaches. A row for one customer account is
     * priced for that customer, as the storefront prices the account once it
     * signs in: its own id and its own groups with their parents, whatever group
     * the row also names (PriceContext::withCustomer()). Every other row prices
     * under previewGroups().
     *
     * @param array $row The price row values.
     *
     *
     * @since  2.0.0
     */
    private static function previewContext(array $row): PriceContext
    {
        $currencyId = (int) ($row['currency_id'] ?? 0);
        $userId = (int) ($row['user_id'] ?? 0);

        $context = PriceContext::forIndex(
            currencyId: $currencyId > 0 ? $currencyId : Currency::getDefault()->getId(),
            placeId: (int) ($row['country_id'] ?? 0),
            usergroupId: 0,
        );

        if ($userId > 0) {
            return $context->withCustomer(customer: new User(identifier: $userId));
        }

        return $context->withUserGroups(groups: self::previewGroups(usergroupId: (int) ($row['usergroup_id'] ?? 0)));
    }

    /**
     * The pricing context of an any-context price row, the one the product's price card shows its figures for: the
     * shop's default currency, no place, the anonymous visitor ({@see self::previewContext()}). The items list prices
     * its Price column under it, each product at its opening quantity as the shop's cards price it.
     *
     * @since  3.0.0
     */
    public static function anyContext(): PriceContext
    {
        return self::previewContext(row: []);
    }

    /**
     * How a figure the prices tab works out live is written: the separators the row's currency formats its amounts
     * with (Currency::format()), so "after discounts" reads 11,16 beside a final price of 12,40 in a shop that writes
     * a comma, and 1.234,50 with a dot between thousands. The shop's default currency's when the row names none; a dot
     * and no thousands separator when none can be read. A number input keeps the dot it posts.
     *
     * @param Currency|null $currency The row's currency, null for the shop's default.
     *
     * @return array{decimalSeparator: string, thousandSeparator: string}
     *
     * @since  3.0.0
     */
    public static function figureFormat(?Currency $currency): array
    {
        try {
            $currency ??= Currency::getDefault();

            return ['decimalSeparator' => $currency->getDecimalSeparator(), 'thousandSeparator' => $currency->getThousandSeparator()];
        } catch (Throwable) {
            return ['decimalSeparator' => '.', 'thousandSeparator' => ''];
        }
    }

    /**
     * The coefficients the variants grid's price cells preview with (combinations.js, com_alfa.combinations.priceCoef):
     * the product's any-context set (rowPreview()) with its base net, and one more set for each discount rules switch
     * the variants shown hold (apply, excluded), previewed for a variant that holds it: at most two more previews,
     * whatever the number of variants. A cell names its set (rulesSet()); the product's serves every variant that
     * follows the product. The product form's grid and the items list's price window both draw their cells with it.
     *
     * @param int $itemId The product.
     * @param object[] $combinations The variants the grid shows: their id and discount_rules.
     *
     * @return array The product's preview with baseNet, and sets: set name => {a, b, discounts}.
     *
     * @since  3.0.0
     */
    public static function gridCoefficients(int $itemId, array $combinations): array
    {
        $coef = self::rowPreview($itemId, []);
        $coef['baseNet'] = self::baseNet($itemId);
        $coef['sets'] = [];

        foreach ($combinations as $combination) {
            $set = self::rulesSet(combination: $combination);

            if ($set !== 'product' && !isset($coef['sets'][$set])) {
                $preview = self::rowPreview($itemId, [], combinationId: (int) $combination->id);
                $coef['sets'][$set] = ['a' => $preview['a'], 'b' => $preview['b'], 'discounts' => $preview['discounts']];
            }
        }

        return $coef;
    }

    /**
     * The coefficient set of the discount rules a variant takes, as a grid cell names it (data-quick-rules): product
     * while the variant follows the product, apply or excluded by its own switch.
     *
     * @param object $combination The variant: its discount_rules (NULL as the product, 1 apply, 0 excluded).
     *
     * @since  3.0.0
     */
    public static function rulesSet(object $combination): string
    {
        $switch = $combination->discount_rules ?? null;

        return $switch === null ? 'product' : ((int) $switch === 1 ? 'apply' : 'excluded');
    }

    /**
     * The user groups a price row with no customer account previews under: an
     * any-group row prices as the anonymous visitor, the guest group and its
     * parents; a row scoped to group G prices as a member of G, who holds G and
     * every parent of G. A group that no longer exists has no parents.
     *
     * @param int $usergroupId The row's user group; 0 for any group.
     *
     * @return int[]
     *
     * @since  2.0.0
     */
    private static function previewGroups(int $usergroupId): array
    {
        if ($usergroupId <= 0) {
            return PriceContext::customerGroups(customer: new User());
        }

        return array_values(array_unique(array_merge([$usergroupId], PriceContext::groupLineage(groupId: $usergroupId))));
    }

    /**
     * The quantity a price row previews at: the first unit of its tier, else one.
     *
     * @param array $row The price row values.
     *
     *
     * @since  2.0.0
     */
    private static function previewQuantity(array $row): int
    {
        return max(1, (int) (float) ($row['quantity_start'] ?? 0) ?: 1);
    }

    /**
     * The frontend pricing result for ONE price row, computed by the SAME
     * site services the shop uses (PriceDataLoader + PriceComputationEngine)
     * under the row's OWN dimensions (currency/country/group/user, quantity
     * tier; see previewContext()). Discounts and fixed amounts make the
     * pipeline affine, so two probe runs (net 1000 and 2000) recover
     * final = a*net + b, which the editor uses to show the live final price
     * AND to invert it when the final price is typed. taxFactor covers the
     * override pair (discounts suppressed there by definition). baseNet is the
     * item base an ADJUST row applies its delta to, resolved under the same
     * dimensions (see baseNet()).
     *
     * A product as its item form holds it is previewed through $unsaved: the
     * categories and manufacturers the form holds now stand in for the stored
     * links, and the same loader queries and the same engine run on it
     * (PriceDataLoader::forUnsavedItem()), so the answer is the one the product
     * gives once it is saved with them. That is a product not saved yet ($itemId
     * 0), and a saved product whose form holds other memberships than it has
     * stored; everything else of a saved product, its price rows among them, is
     * read as stored. The base of a product not saved yet is the engine's for a
     * product with no stored price row; the base serves an adjust row only, and
     * adjust rows belong to combinations, which a product gets once saved.
     * Without $unsaved a new item gets the neutral preview the editor renders
     * before it knows the item's categories, and a saved item its stored one.
     *
     * A variant's own row ($combinationId, its Studio) takes the discount rules
     * the variant takes: by its own switch as the engine resolves it for the
     * unit (PriceDataCollection::getUnitDiscountsFor()), the rules even while
     * the product is excluded, none, or the product's when it follows the
     * product; of those, the rules that take in the variant (a rule naming
     * other variants does not, nor one whose exception names it). The switch
     * is the choice its Studio holds now when given, else the one it stores.
     *
     * @param int $itemId The item id (0 = a product not saved yet).
     * @param array $row The price row values.
     * @param UnsavedItem|null $unsaved The product as its item form holds it; its id is $itemId (0 when not saved yet).
     * @param int $combinationId The variant whose row it is; 0 for the product's own.
     * @param string|null $variantRules The variant's switch as its Studio holds it: '' as the product, '1' the rules
     *                                  apply, '0' excluded from every rule; null for the one it stores.
     *
     * Public so ItemController::pricePreview() can serve LIVE coefficient
     * refreshes when a row's dimension selects change in the editor.
     *
     * For an existing item, a preview that cannot be computed is refused, never
     * answered with substitute figures (a tax factor of 1.0): the editors invert
     * a typed Final with these figures and store the result. A product not saved
     * yet, or a form, that has no category is refused for the same reason: no
     * tax can be matched to it, and the item form cannot be saved without one.
     *
     * @return array{a: float, b: float, taxFactor: float, decimals: int, taxes: array, discounts: array, baseNet: float, baseSale: bool, excluded: bool}
     *
     * @throws RuntimeException When the row's currency, rules or base cannot be resolved, or the form's product has no category.
     * @throws InvalidArgumentException When $unsaved is another product than $itemId, the combination is not the
     *                                  item's, or the variant's choice is none of the three.
     *
     * @since  2.0.0
     */
    public static function rowPreview(int $itemId, array $row, ?UnsavedItem $unsaved = null, int $combinationId = 0, ?string $variantRules = null): array
    {
        $loader = null;
        $subject = (string) $itemId;

        if ($unsaved !== null) {
            if ($unsaved->id() !== max(0, $itemId)) {
                throw new InvalidArgumentException('The form\'s product is not the item previewed.');
            }

            if (!$unsaved->hasCategory()) {
                throw new RuntimeException(Text::_('COM_ALFA_PRICES_FINAL_CATEGORY_FIRST'));
            }

            $itemId = $unsaved->id();
            $loader = PriceDataLoader::forUnsavedItem(item: $unsaved);
            $subject = $unsaved->cacheKey();
        } elseif ($itemId <= 0) {
            return ['a' => 1.0, 'b' => 0.0, 'taxFactor' => 1.0, 'decimals' => 2, 'taxes' => [], 'discounts' => [], 'baseNet' => 0.0, 'baseSale' => false, 'excluded' => false]
                + self::figureFormat(currency: null);
        }

        // The unit's own switch: a variant's (1, 0, or null as the product), the product's own for its rows.
        $reader = $loader ?? new PriceDataLoader();
        $unitSwitch = $combinationId > 0
            ? self::variantSwitch(itemId: $itemId, combinationId: $combinationId, choice: $variantRules, loader: $reader)
            : null;

        $quantity = self::previewQuantity(row: $row);
        $key = implode('-', [
            $subject,
            (int) ($row['currency_id'] ?? 0),
            (int) ($row['country_id'] ?? 0),
            (int) ($row['usergroup_id'] ?? 0),
            (int) ($row['user_id'] ?? 0),
            $quantity,
            $unitSwitch ?? 'product',
            // A rule may name one variant: the unit is part of what is previewed.
            $combinationId,
        ]);

        if (isset(self::$previews[$key])) {
            return self::$previews[$key];
        }

        $context = self::previewContext(row: $row);

        $collection = $reader->loadBatch(productIds: [$itemId], context: $context);
        $discounts = $collection->getUnitDiscountsFor($itemId, $unitSwitch, $combinationId);
        $taxes = $collection->getTaxesFor($itemId);
        $engine = new PriceComputationEngine();

        $probe = static fn (float $value) => $engine->compute(
            productId: $itemId,
            quantity: $quantity,
            prices: [(object) [
                'value' => $value,
                'override_value' => null,
                'quantity_start' => $row['quantity_start'] ?? null,
                'quantity_end' => $row['quantity_end'] ?? null,
            ]],
            discounts: $discounts,
            taxes: $taxes,
            context: $context,
        );

        $low = $probe(1000.0);
        $high = $probe(2000.0);

        $a = ($high->getPrice()->getAmount() - $low->getPrice()->getAmount()) / 1000.0;
        $b = $low->getPrice()->getAmount() - ($a * 1000.0);

        // The row's currency dictates the precision of every money
        // figure (EUR 2, JPY 0, BTC 8); nets carry two guard digits more
        // so any final price stays reachable by back-computation.
        $rowCurrency = ((int) ($row['currency_id'] ?? 0)) > 0
            ? Currency::loadById((int) $row['currency_id'])
            : Currency::getDefault();

        $preview = [
            'a' => $a,
            'b' => round($b, 6),
            'taxFactor' => $engine->taxFactor(taxes: $taxes),
            'decimals' => $rowCurrency->getDecimalPlaces(),
            ...self::figureFormat(currency: $rowCurrency),
            'taxes' => array_map(
                static fn ($tax) => ['name' => $tax->name, 'rate' => $tax->rate],
                $high->getTaxes()->getApplied(),
            ),
            'discounts' => array_map(
                static fn ($discount) => [
                    'id' => (int) $discount->id,
                    'name' => $discount->name,
                    'percent' => $discount->percent,
                    'type' => $discount->type,
                    'timing' => $discount->timing,
                ],
                $high->getDiscounts()->getApplied(),
            ),
            // The unit's own switch: excluded from every discount rule, so no rule is listed above.
            'excluded' => !$collection->rulesApplyForUnit($itemId, $unitSwitch),
        ];

        // The base an adjust row applies its delta to, under this same context
        // and quantity, and whether it is a sale (then the engine runs no regular
        // discount on the variant).
        $resolution = self::baseResolution(itemId: $itemId, row: $row, loader: $loader);
        $preview['baseNet'] = (float) $resolution['base_net'];
        $preview['baseSale'] = (bool) $resolution['base_sale'];

        return self::$previews[$key] = $preview;
    }

    /**
     * The discount rules switch a variant's rows preview under: the choice its Studio holds now when one is given ('' as
     * the product, '1' the rules apply, '0' excluded from every rule), else the switch it stores, read by the loader
     * the engine reads it with when it prices the variant. A combination that is not the item's is refused.
     *
     * @param int $itemId The item.
     * @param int $combinationId The variant.
     * @param string|null $choice The choice its Studio holds; null for the stored switch.
     * @param PriceDataLoader $loader The preview's loader.
     *
     * @return int|null 1 the rules apply, 0 none, null as the product.
     *
     * @throws InvalidArgumentException When the combination is not the item's, or the choice is none of the three.
     *
     * @since  3.0.0
     */
    private static function variantSwitch(int $itemId, int $combinationId, ?string $choice, PriceDataLoader $loader): ?int
    {
        if (self::combinationItem(combinationId: $combinationId) !== $itemId) {
            throw new InvalidArgumentException('The combination is not the item\'s.');
        }

        return match ($choice) {
            null => $loader->combinationDiscountSwitch($combinationId),
            '' => null,
            '1' => 1,
            '0' => 0,
            default => throw new InvalidArgumentException('A variant\'s discount rules choice is empty (as the product), 1 or 0.'),
        };
    }

    /**
     * The item a combination belongs to, read once a request.
     *
     * @param int $combinationId The combination.
     *
     * @return int The item id; 0 when there is no such combination.
     *
     * @since  3.0.0
     */
    private static function combinationItem(int $combinationId): int
    {
        if (!\array_key_exists($combinationId, self::$combinationItems)) {
            $db = Factory::getContainer()->get('DatabaseDriver');
            self::$combinationItems[$combinationId] = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('item_id'))
                    ->from($db->quoteName('#__alfa_item_combinations'))
                    ->where($db->quoteName('id') . ' = ' . $combinationId),
            )->loadResult();
        }

        return self::$combinationItems[$combinationId];
    }

    /**
     * The select option lists, loaded once per request and shared by every
     * editor on the page: the published currencies, the places that are
     * published with every parent place (the market rule of
     * RecordPickerPolicy) and the user groups. The accounts are not listed:
     * a row's User searches them as typed (AccountSearch).
     *
     * @return array{currencies: array, places: array, usergroups: array, users: array}
     *
     * @since  2.0.0
     */
    protected static function loadOptions(): array
    {
        if (self::$options !== null) {
            return self::$options;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $load = static fn (string $query): array => KeyedColumn::read(db: $db, query: $query, key: 'id', column: 'val');

        $catalogue = self::catalogue();
        $places = [];

        // The places the storefront offers, read from the published countries down, never the whole table.
        foreach (PlaceTree::offered() as $place) {
            $places[(int) $place->id] = str_repeat('- ', (int) $place->depth) . $place->name;
        }

        $currencies = [];

        foreach ($catalogue['currencies'] as $id => $currency) {
            if ($currency['state'] === 1) {
                $currencies[$id] = $currency['text'];
            }
        }

        self::$options = [
            'currencies' => $currencies,
            'places' => $places,
            'usergroups' => $load('SELECT `id`, `title` AS val FROM `#__usergroups` ORDER BY `lft`'),
            // The accounts are searched as typed (AccountSearch), never listed whole: an editor names the ones its rows
            // hold (optionsFor()).
            'users' => [],
        ];

        return self::$options;
    }

    /**
     * The option lists of one editor: the shared lists, plus every place and
     * currency its own rows hold that the lists do not offer, named with its
     * state so a held value is still shown and selected (a currency or a
     * country unpublished since the row was saved). A held place that is not
     * offered is also listed under placeNotes, with the language key of the
     * row's note.
     *
     * A held place that was DELETED is listed too, as "#<id> (deleted)" with its
     * own note: the select keeps the row's place, so saving the
     * form unchanged writes it back, and the row never becomes a price for every
     * place because its option was missing.
     *
     * The accounts its rows hold are named (users), each row's User offering its
     * own and searching the others. A held customer group or account that was
     * DELETED is listed the same way as a deleted place, for the same reason.
     *
     * @param array $rows The editor's rows (assoc arrays or objects).
     *
     * @return array{currencies: array, places: array, usergroups: array, users: array, placeNotes: array<int, string>}
     *
     * @since  2.2.0
     */
    private static function optionsFor(array $rows): array
    {
        $options = self::loadOptions() + ['placeNotes' => []];
        $catalogue = self::catalogue();
        $held = static function (string $column) use ($rows): array {
            $ids = array_map(static fn ($row): int => (int) (((array) $row)[$column] ?? 0), $rows);

            return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        };

        // The held places not offered: their chains and names, read for them alone.
        $notOffered = array_values(array_filter($held('country_id'), static fn (int $id): bool => !isset($options['places'][$id])));
        $tree = $notOffered === [] ? [] : PlaceTree::tree(placeIds: $notOffered);
        $names = $notOffered === [] ? [] : PlaceTree::names(placeIds: $notOffered);

        foreach ($notOffered as $id) {
            $deleted = !isset($tree[$id]);
            $options['places'][$id] = RecordPickerPolicy::placeLabel(
                text: $deleted ? '#' . $id : ($names[$id] ?? '#' . $id),
                reason: RecordPickerPolicy::placeReason(id: $id, tree: $tree),
            );
            $options['placeNotes'][$id] = $deleted ? 'COM_ALFA_PRICE_PLACE_DELETED' : 'COM_ALFA_PRICE_PLACE_NOT_ELIGIBLE';
        }

        // The accounts the rows hold, named; the picker searches every other one.
        $options['users'] = AccountSearch::labels(userIds: $held('user_id'));

        // A held customer group or account deleted in Joomla since: listed as "#<id> (deleted)", so the select keeps
        // the row's audience and saving the form unchanged never turns the price into one for every group or customer.
        foreach (['usergroup_id' => 'usergroups', 'user_id' => 'users'] as $column => $list) {
            foreach ($held($column) as $id) {
                $options[$list][$id] ??= Text::sprintf('COM_ALFA_SCOPE_ENTITY_DELETED', $id);
            }
        }

        foreach ($held('currency_id') as $id) {
            if (isset($options['currencies'][$id]) || !isset($catalogue['currencies'][$id])) {
                continue;
            }

            $state = $catalogue['currencies'][$id]['state'] === -2 ? 'COM_ALFA_CURRENCY_MARK_TRASHED' : 'COM_ALFA_CURRENCY_MARK_UNPUBLISHED';
            $options['currencies'][$id] = $catalogue['currencies'][$id]['text'] . ' (' . Text::_($state) . ')';
        }

        return $options;
    }

    /**
     * Every currency (its text and state), read once per request. The places are read by PlaceTree: the offered ones
     * from the published countries down, a held one by its own chain.
     *
     * @return array{currencies: array<int, array{text: string, state: int}>}
     *
     * @since  2.2.0
     */
    private static function catalogue(): array
    {
        if (self::$catalogue !== null) {
            return self::$catalogue;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $currencies = $db->setQuery('SELECT `id`, CONCAT(`name`, " (", `code`, ")") AS `text`, `state` FROM `#__alfa_currencies` ORDER BY `ordering`')->loadAssocList() ?: [];
        $byId = [];

        foreach ($currencies as $currency) {
            $byId[(int) $currency['id']] = ['text' => (string) $currency['text'], 'state' => (int) $currency['state']];
        }

        return self::$catalogue = [
            'currencies' => $byId,
        ];
    }
}
