<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\AlfapricesField;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Inventory\BackorderPolicy;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\QuantityDecimal;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * The Combination Studio body: identity, prices (the discount rules switch,
 * full matrix + adjust deltas), logistics overrides (blank = inherit) and per-language text
 * overrides using the item form's REAL MultilingualEditor fields. The
 * variant's own gallery renders in the popup template around this layout.
 *
 * @var array $displayData
 *   - object $combination Combination row (+price_rows, media_ids, translations, value labels)
 *   - array  $descriptors Override descriptors (ItemFieldsAdminHelper::getCombinationOverrideDescriptors)
 *   - array  $methods     The variant's shipping and payment lists, by kind (shipment, payment): each its choice
 *                         (inherit, all, only), ids, and the methods it may name by the one rule of the record
 *                         pickers (id => {name}, marked); a kind absent when the window does not offer it
 *   - array  $languages   Content languages [{tag,key,title}]
 *   - object $escaper     View for ->escape()
 */
$combination = $displayData['combination'];
$descriptors = (array) $displayData['descriptors'];
$languages = (array) $displayData['languages'];
$view = $displayData['escaper'];

$combinationId = (int) $combination->id;
$base = 'jform[combinations][' . $combinationId . ']';
$methodLists = (array) ($displayData['methods'] ?? []);

// Parent item values shown as placeholders (a blank combination field inherits
// the item); falls back to the given text when the item has no value.
$item = $displayData['item'] ?? null;
$parentPlaceholder = static function (string $field, string $fallback) use ($item, $view): string {
    $value = $item->{$field} ?? null;

    return ($value !== null && $value !== '') ? $view->escape($value) : $fallback;
};

$scalarFields = array_filter($descriptors, static fn ($d) => !$d->multilingual);
$textFields = array_filter($descriptors, static fn ($d) => $d->multilingual);

// Distribute the translatable fields like the main product: Name on TOP, the
// stock messages with the Logistics/Stock group, the rest (descriptions) in General.
$stockMessageNames = ['stock_low_message', 'stock_zero_message'];
$nameDescriptor = null;
$descFields = [];
$stockMessageFields = [];

foreach ($textFields as $descriptor) {
    if ($descriptor->name === 'name') {
        $nameDescriptor = $descriptor;
    } elseif (in_array($descriptor->name, $stockMessageNames, true)) {
        $stockMessageFields[] = $descriptor;
    } else {
        $descFields[] = $descriptor;
    }
}

// The variant's own gallery form (built by the wrapper) renders in the Media tab.
$galleryForm = $displayData['galleryForm'] ?? null;

// Split the scalar overrides into the SAME captioned groups the main product
// uses (Dimensions vs everything-stock), so Logistics reads identically. A
// virtual product ships nothing: its descriptors hold no dimensions at all
// (getCombinationOverrideDescriptors(virtual: true)), so none is drawn here or
// counted in the tab badges below, and the persist loop leaves the columns
// alone, as it skips keys the editor never posted.
$stockOverrides = [];
$dimensionOverrides = [];

// The variant's own discount rules switch sits with its prices, as the product's does, not among the stock overrides.
$rulesDescriptor = null;

foreach ($scalarFields as $descriptor) {
    if ($descriptor->name === 'discount_rules') {
        $rulesDescriptor = $descriptor;

        continue;
    }

    if (in_array($descriptor->name, \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::COMBINATION_DIMENSION_FIELDS, true)) {
        $dimensionOverrides[] = $descriptor;
    } else {
        $stockOverrides[] = $descriptor;
    }
}

// Quantity rules are exact decimals, shown without trailing zeros. A rule of
// exactly zero follows the item like a blank one, so it shows blank.
$quantityRules = ['quantity_min', 'quantity_max', 'quantity_step'];
$quantityRuleText = static function (mixed $value): string {
    $rule = QuantityDecimal::parse(value: $value);

    return ($rule === null || QuantityDecimal::isZero(a: $rule)) ? '' : QuantityDecimal::display(a: $rule);
};

// What the variant holds of its own, counted as the variants table counts it: a badge on each tab with how many
// (none at 0), and on each field with its own value a note and a button that gives it back to the product, cleared on
// Save (combinations.js).
$own = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::ownValues(combination: $combination, descriptors: $descriptors);
$ownLanguages = [];

foreach ($own['fields'] as $ownField) {
    $ownLanguages[$ownField['field']][] = preg_match('/\(([^()]*)\)$/', $ownField['label'], $m) === 1 ? $m[1] : '';
}

$tabTitle = static function (string $key, string $tab) use ($own, $view): string {
    $count = (int) ($own['tabs'][$tab] ?? 0);

    return $view->escape(Text::_($key)) . ($count > 0
        ? ' <span class="badge bg-secondary studio-own-count" data-own-count="' . $tab . '" title="' . $view->escape(Text::_('COM_ALFA_COMBINATION_TAB_OWN_DESC')) . '">' . $count . '</span>'
        : '');
};

// The note and the button of a field with a value of its own: one per field, its languages named for a text.
$ownNote = static function (string $field, string $tab, bool $text) use ($ownLanguages, $view): string {
    $languages = array_filter($ownLanguages[$field] ?? []);

    return '<span class="studio-own" data-own-note>'
        . '<span class="badge bg-info-subtle text-info-emphasis">' . $view->escape($text && $languages ? Text::sprintf('COM_ALFA_COMBINATION_OWN_VALUE_IN', implode(', ', $languages)) : Text::_('COM_ALFA_COMBINATION_OWN_VALUE')) . '</span>'
        . ' <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-own-clear data-own-tab="' . $tab . '" data-own-weight="' . max(1, \count($ownLanguages[$field] ?? [])) . '">'
        . Text::_('COM_ALFA_COMBINATION_AS_PRODUCT') . '</button></span>';
};

// One override control (select for option fields, number otherwise), blank =
// inherit the item (its value shows as the placeholder).
$renderOverride = static function (object $descriptor) use ($base, $view, $combination, $parentPlaceholder, $item, $quantityRules, $quantityRuleText, $ownLanguages, $ownNote): string {
    $name = $descriptor->name;
    $current = $combination->{$name};

    $label = '<label class="form-label small mb-0 text-muted" title="' . $view->escape($descriptor->description) . '">'
        . $view->escape($descriptor->label) . '</label>';

    if ($descriptor->options) {
        // "Inherit" posts a RESERVED TOKEN, not '': `backorder`'s own option list
        // already contains an empty value meaning "follow the shop", and two
        // value="" entries would be one control with two different meanings,
        // indistinguishable to the merchant and identical to the persist layer.
        $control = '<select class="form-select form-select-sm" name="' . $base . '[' . $name . ']">'
            . '<option value="' . BackorderPolicy::INHERIT_TOKEN . '"' . ($current === null ? ' selected' : '') . '>'
            . Text::_('COM_ALFA_COMBINATION_OVR_INHERIT') . '</option>';

        foreach ($descriptor->options as $option) {
            $selected = $current !== null && (string) $current === (string) $option->value ? ' selected' : '';
            $control .= '<option value="' . $view->escape($option->value) . '"' . $selected . '>' . $view->escape($option->text) . '</option>';
        }

        $control .= '</select>';
    } elseif (\in_array($name, $quantityRules, true)) {
        $parentRule = $quantityRuleText(value: $item->{$name} ?? null);
        $control = '<input type="number" step="any" class="form-control form-control-sm" name="' . $base . '[' . $name . ']"'
            . ' value="' . $view->escape(var: $quantityRuleText(value: $current)) . '"'
            . ' placeholder="' . ($parentRule !== '' ? $view->escape(var: $parentRule) : Text::_('COM_ALFA_COMBINATION_OVR_INHERIT')) . '">';
    } else {
        $control = '<input type="number" step="any" class="form-control form-control-sm" name="' . $base . '[' . $name . ']"'
            . ' value="' . ($current !== null ? $view->escape($current) : '') . '"'
            . ' placeholder="' . $parentPlaceholder($name, Text::_('COM_ALFA_COMBINATION_OVR_INHERIT')) . '">';
    }

    if (!isset($ownLanguages[$name])) {
        return '<div>' . $label . $control . '</div>';
    }

    return '<div data-own-value>' . $label . ' ' . $ownNote($name, 'combo-logistics', false) . $control . '</div>';
};


// REAL item-form fields for the text overrides: same MultilingualEditor UX as
// the item itself. Requiredness/defaults are stripped: blank = inherit.
$textForm = new Form('com_alfa.combination.texts.' . $combinationId, ['control' => $base]);
$textForm->loadFile(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/item.xml', false);

foreach ($textFields as $descriptor) {
    $textForm->setFieldAttribute($descriptor->name, 'required', 'false');
    $textForm->setFieldAttribute($descriptor->name, 'default', '');
    // Strip showon rules inherited from item.xml; their switch fields are
    // not part of this form, and core showon.js crashes on missing targets.
    $textForm->setFieldAttribute($descriptor->name, 'showon', '');
    // The variant's own help where an empty text means the product's, not the shop's (the item form's
    // variant_description), as the other fields of this window take it (getCombinationOverrideDescriptors()).
    $textForm->setFieldAttribute($descriptor->name, 'description', (string) ($textForm->getFieldAttribute($descriptor->name, 'variant_description') ?: $textForm->getFieldAttribute($descriptor->name, 'description')));
    // Point the editor at THIS combination's translations, not the item's: its
    // setup() reads flat lang values straight from the DB by the form's id, so
    // it must read #__alfa_item_combinations_<lang>, not #__alfa_items_<lang>.
    $textForm->setFieldAttribute($descriptor->name, 'multilingual_table', '#__alfa_item_combinations');
    $textForm->setFieldAttribute($descriptor->name, 'multilingual_pk', 'id_item_combination');
}

// The field loads its saved values from the DB keyed by the form's 'id' (the
// per-field bind is ignored by setup()), so aim the form at this combination.
$textForm->bind(['id' => $combinationId]);

// A text field, with its note and button when it has a text of its own in a language.
$renderText = static function (string $name, string $tab) use ($ownLanguages, $ownNote, $textForm): string {
    $field = $textForm->renderField($name);

    return isset($ownLanguages[$name]) ? '<div data-own-value>' . $field . $ownNote($name, $tab, true) . '</div>' : $field;
};

// The variant's discount rules switch, drawn as the product's: the radio buttons of the item form's field, with
// "As the product" first. That choice posts the inherit value and is chosen while the variant stores none.
$rulesForm = null;

if ($rulesDescriptor !== null) {
    $rulesForm = new Form('com_alfa.combination.rules.' . $combinationId, ['control' => $base]);
    $rulesForm->loadFile(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/item.xml', false, '//field[@name="discount_rules"]');

    $rulesField = dom_import_simplexml($rulesForm->getFieldXml('discount_rules'));
    $asProduct = $rulesField->ownerDocument->createElement('option', 'COM_ALFA_COMBINATION_DISCOUNT_RULES_AS_PRODUCT');
    $asProduct->setAttribute('value', $rulesDescriptor->inherit_value);
    $rulesField->insertBefore($asProduct, $rulesField->firstChild);

    $rulesForm->setFieldAttribute('discount_rules', 'default', $rulesDescriptor->inherit_value);
    $rulesForm->setFieldAttribute('discount_rules', 'description', 'COM_ALFA_COMBINATION_DISCOUNT_RULES_DESC');
    // The variant's price rows below preview under the choice it holds: prices.js finds it by this attribute.
    $rulesForm->setFieldAttribute('discount_rules', 'data-price-variant-rules', (string) $combinationId);

    $storedRules = $combination->discount_rules ?? null;
    $rulesForm->bind(['discount_rules' => $storedRules === null ? $rulesDescriptor->inherit_value : (string) (int) $storedRules]);
}

// Field-plugin action buttons for THIS variant (onGetFieldActions, context
// 'combination'): every field participating in the combination may offer
// buttons, same pipeline as the order payment actions.
$combinationActions = [];

try {
    $participatingFieldIds = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::getCombinationFieldIds(
        itemId: (int) $combination->item_id,
    );

    if ($participatingFieldIds) {
        $db = \Joomla\CMS\Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->qn('#__alfa_item_fields'))
                ->whereIn($db->qn('id'), $participatingFieldIds),
        );

        foreach ($db->loadObjectList() ?: [] as $participatingField) {
            foreach (
                \Alfa\Component\Alfa\Administrator\Helper\ActionRegistry::getItemFieldActions(
                    field: $participatingField,
                    scope: 'combination',
                    scopeId: $combinationId,
                    itemId: (int) $combination->item_id,
                ) as $combinationAction
            ) {
                $combinationActions[] = ['field' => $participatingField, 'action' => $combinationAction];
            }
        }
    }
} catch (\Throwable $actionError) {
    $combinationActions = [];
}
?>
<div class="studio-body">

    <?php if ($combinationActions) : ?>
        <div class="studio-section d-flex align-items-center flex-wrap gap-2">
            <span class="fw-semibold text-muted me-1">
                <span class="icon-cogs" aria-hidden="true"></span> <?php echo Text::_('COM_ALFA_FIELD_ACTIONS'); ?>:
            </span>
            <?php
            $actionButton = new \Joomla\CMS\Layout\FileLayout('actions.button', null, ['component' => 'com_alfa', 'client' => 1]);

            foreach ($combinationActions as $entry) {
                echo $actionButton->render([
                    'action' => $entry['action'],
                    'context' => 'itemfield',
                    'id' => (int) $entry['field']->id,
                    'data' => [
                        'scope' => 'combination',
                        'scope_id' => $combinationId,
                        'item_id' => (int) $combination->item_id,
                    ],
                ]);
            }
            ?>
        </div>
    <?php endif; ?>

    <?php if ($nameDescriptor !== null) : ?>
        <div class="studio-section studio-name form-vertical">
            <?php echo $renderText('name', ''); ?>
        </div>
    <?php endif; ?>

    <?php echo HTMLHelper::_('uitab.startTabSet', 'combinationStudioTabs', ['active' => 'combo-general', 'recall' => false]); ?>

    <?php // General: identity + descriptions?>
    <?php echo HTMLHelper::_('uitab.addTab', 'combinationStudioTabs', 'combo-general', $tabTitle('COM_ALFA_TAB_ITEM', 'combo-general')); ?>
        <div class="studio-section">
            <h5><?php echo Text::_('COM_ALFA_COMBINATION_IDENTITY'); ?></h5>
            <?php // The three codes share the width in thirds, as on the product form, and stack on a phone. ?>
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-0 text-muted" for="studio-sku-<?php echo $combinationId; ?>"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></label>
                    <?php // The box the variants grid and the items list's windows draw a variant's SKU with. ?>
                    <?php echo \Joomla\CMS\Layout\LayoutHelper::render('combinations.sku', [
                        'combination' => $combination,
                        'base'        => $base,
                        'placeholder' => (string) ($item->sku ?? ''),
                        'id'          => 'studio-sku-' . $combinationId,
                    ], null, ['component' => 'com_alfa', 'client' => 1]); ?>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-0 text-muted"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_GTIN'); ?></label>
                    <input type="text" class="form-control form-control-sm" name="<?php echo $base; ?>[gtin]"
                           value="<?php echo $view->escape($combination->gtin); ?>"
                           placeholder="<?php echo $parentPlaceholder('gtin', '-'); ?>">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-0 text-muted"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_MPN'); ?></label>
                    <input type="text" class="form-control form-control-sm" name="<?php echo $base; ?>[mpn]"
                           value="<?php echo $view->escape($combination->mpn); ?>"
                           placeholder="<?php echo $parentPlaceholder('mpn', '-'); ?>">
                </div>
            </div>
        </div>
        <?php if ($descFields) : ?>
            <div class="studio-section form-vertical">
                <h5><?php echo Text::_('COM_ALFA_COMBINATION_TEXTS'); ?></h5>
                <p class="studio-hint"><?php echo Text::_('COM_ALFA_COMBINATION_TEXTS_DESC'); ?></p>
                <?php foreach ($descFields as $descriptor) : ?>
                    <?php echo $renderText($descriptor->name, 'combo-general'); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php // Logistics: stock then dimensions, mirroring the main product?>
    <?php echo HTMLHelper::_('uitab.addTab', 'combinationStudioTabs', 'combo-logistics', $tabTitle('COM_ALFA_TAB_ITEM_LOGISTICS', 'combo-logistics')); ?>
        <div class="studio-section">
            <div class="row">
                <div class="col-lg-6">
                        <?php
                        // Stock per location, read from the stock records: every enabled
                        // location plus any other location still holding stock. A variant
                        // that tracks stock renders each figure with a hidden copy of it, so
                        // the save applies only the figures the operator changed and never
                        // puts back units sold while the Studio was open. A variant that does
                        // not track stock renders EMPTY opening inputs: switching tracking on
                        // needs the quantity on hand at every one of them (0 included), and
                        // what is recorded only shows as a hint.
                        $locDb = Factory::getContainer()->get('DatabaseDriver');
                        $stockLocations = (new InventoryAvailabilityService())->locationBreakdown(
                            itemId: (int) $item->id,
                            combinationId: (int) $combination->id,
                        );
                        $tracksStock = (int) ($combination->manage_stock ?? $item->manage_stock ?? 0) === 1;
                        $hasBreakdown = \count($stockLocations) > 1;
                        $recordedStock = 0.0;

                        foreach ($stockLocations as $stockLocation) {
                            $recordedStock += (float) $stockLocation['physical'];
                        }

                        $figureOf = static fn (float $quantity): string => $view->escape(InventoryAvailabilityService::formatQuantity(value: $quantity));

                        // A tracked variant's figure at a location: the box the items list's stock window draws for
                        // it too (combinations.locationstock), under this window's own keys; reserved has its column.
                        $locationStockLayout = new \Joomla\CMS\Layout\FileLayout('combinations.locationstock', null, ['component' => 'com_alfa', 'client' => 1]);
                        $stockBox = static fn (array $stockLocation, string $align): string => $locationStockLayout->render([
                            'locationId'   => (int) $stockLocation['location_id'],
                            'enabled'      => !empty($stockLocation['published']),
                            'figures'      => ['physical' => (float) $stockLocation['physical'], 'reserved' => (float) $stockLocation['reserved']],
                            'name'         => 'jform[combination_inventory_stock]',
                            'baselineName' => 'jform[combination_inventory_stock_baseline]',
                            'reserved'     => false,
                            'align'        => $align,
                            'label'        => ($combination->label ?? '') . ', ' . $stockLocation['title'],
                        ]);
                        ?>
                        <?php if ($hasBreakdown) : ?>
                            <div class="table-responsive">
                            <table class="table table-sm mt-2 mb-1">
                                <thead><tr>
                                    <th><?php echo Text::_('COM_ALFA_INVENTORY_HEADING_LOCATION'); ?></th>
                                    <th class="w-25 text-end"><?php echo Text::_('COM_ALFA_FORM_LBL_ITEM_STOCK'); ?></th>
                                    <th class="w-25 text-end"><?php echo Text::_('COM_ALFA_LOCATION_HEADING_RESERVED'); ?></th>
                                    <th class="w-25 text-end"><?php echo Text::_('COM_ALFA_INVENTORY_HEADING_AVAILABLE'); ?></th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($stockLocations as $stockLocation) : ?>
                                    <?php $stockLocationId = (int) $stockLocation['location_id']; ?>
                                    <tr>
                                        <td><?php echo $view->escape($stockLocation['title']); ?>
                                            <?php if ($stockLocation['is_default']) : ?>
                                                <span class="badge bg-primary"><?php echo Text::_('COM_ALFA_LOCATION_BADGE_DEFAULT'); ?></span>
                                            <?php endif; ?>
                                            <?php if (!$stockLocation['published']) : ?>
                                                <span class="badge bg-secondary"><?php echo Text::_('COM_ALFA_LOCATION_BADGE_DISABLED'); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($tracksStock) : ?>
                                                <?php echo $stockBox($stockLocation, 'text-end'); ?>
                                            <?php else : ?>
                                                <input type="number" step="any" class="form-control form-control-sm text-end"
                                                       name="jform[combination_opening_stock][<?php echo $stockLocationId; ?>]"
                                                       value="" placeholder="<?php echo $figureOf((float) $stockLocation['physical']); ?>">
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-muted"><?php echo $figureOf((float) $stockLocation['reserved']); ?></td>
                                        <td class="text-end text-muted"><?php echo $stockLocation['published'] ? $figureOf((float) $stockLocation['available']) : '-'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            </div>
                            <div class="form-text">
                                <?php echo $tracksStock
                                    ? Text::_('COM_ALFA_INVENTORY_STOCK_BREAKDOWN_HINT')
                                    : $view->escape(Text::sprintf('COM_ALFA_INVENTORY_TRACKING_OPENING_HINT', InventoryAvailabilityService::formatQuantity(value: $recordedStock))); ?>
                            </div>
                        <?php elseif ($stockLocations !== []) : ?>
                            <?php
                            $soleLocation = $stockLocations[0];
                            $soleLocationId = (int) $soleLocation['location_id'];
                            ?>
                            <div class="mb-2">
                                <label class="form-label small mb-0 text-muted"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK'); ?></label>
                                <?php if ($tracksStock) : ?>
                                    <?php echo $stockBox($soleLocation, ''); ?>
                                    <div class="form-text">
                                        <?php echo Text::_('COM_ALFA_INVENTORY_ABBR_RESERVED'); ?> <?php echo $figureOf((float) $soleLocation['reserved']); ?>
                                        - <?php echo Text::_('COM_ALFA_INVENTORY_ABBR_AVAILABLE'); ?> <?php echo $soleLocation['published'] ? $figureOf((float) $soleLocation['available']) : '-'; ?>
                                    </div>
                                <?php else : ?>
                                    <input type="number" step="any" class="form-control form-control-sm"
                                           name="jform[combination_opening_stock][<?php echo $soleLocationId; ?>]"
                                           value="" placeholder="<?php echo $figureOf((float) $soleLocation['physical']); ?>">
                                    <div class="form-text">
                                        <?php echo $view->escape(Text::sprintf('COM_ALFA_INVENTORY_TRACKING_OPENING_HINT', InventoryAvailabilityService::formatQuantity(value: $recordedStock))); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="studio-grid">
                            <?php foreach ($stockOverrides as $descriptor) : ?>
                                <?php echo $renderOverride($descriptor); ?>
                            <?php endforeach; ?>
                        </div>

                        <?php // Dimensions follow the stock policy in one flow: one
                              // variant, one logistics panel. Absent for a virtual
                              // product, whose variants ship nothing. ?>
                        <?php if ($dimensionOverrides) : ?>
                            <div class="studio-grid mt-2">
                                <?php foreach ($dimensionOverrides as $descriptor) : ?>
                                    <?php echo $renderOverride($descriptor); ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php // The variant's shipping and payment lists: as the product's, every method, or the chosen methods
                              // only (ItemMethods), one block per kind. No shipping list for a virtual product, as no
                              // dimensions; a virtual product is paid for, so its payment list shows. The methods
                              // select shows while the chosen methods are the choice (combinations.js). ?>
                        <?php foreach (MethodKind::cases() as $kind) : ?>
                            <?php $methodList = $methodLists[$kind->value] ?? null; ?>
                            <?php if (!\is_array($methodList) || ($kind === MethodKind::Shipment && !empty($item->is_virtual))) : ?>
                                <?php continue; ?>
                            <?php endif; ?>
                            <div class="studio-grid mt-2" data-studio-methods="<?php echo $kind->value; ?>">
                                <div>
                                    <label class="form-label small mb-0 text-muted" for="studio-<?php echo $kind->scopeName(); ?>-<?php echo $combinationId; ?>"
                                           title="<?php echo $view->escape(Text::_($kind->textKey('COM_ALFA_FORM_DESC_ITEM_{KINDS}'))); ?>"><?php echo Text::_($kind->textKey('COM_ALFA_FORM_LBL_ITEM_{KINDS}')); ?></label>
                                    <select class="form-select form-select-sm" id="studio-<?php echo $kind->scopeName(); ?>-<?php echo $combinationId; ?>"
                                            name="<?php echo $base; ?>[<?php echo $kind->scopeName(); ?>]" data-studio-methods-scope>
                                        <?php foreach (['inherit' => 'COM_ALFA_COMBINATION_{KINDS}_AS_PRODUCT', 'all' => 'COM_ALFA_ITEM_{KINDS}_ALL', 'only' => 'COM_ALFA_ITEM_{KINDS}_ONLY'] as $choice => $key) : ?>
                                            <option value="<?php echo $choice; ?>"<?php echo $methodList['choice'] === $choice ? ' selected' : ''; ?>><?php echo Text::_($kind->textKey($key)); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div data-studio-methods-only<?php echo $methodList['choice'] === 'only' ? '' : ' hidden'; ?>>
                                    <label class="form-label small mb-0 text-muted" for="studio-<?php echo $kind->listName(); ?>-<?php echo $combinationId; ?>"
                                           title="<?php echo $view->escape(Text::_($kind->textKey('COM_ALFA_FORM_DESC_ITEM_{KINDS}_ONLY'))); ?>"><?php echo Text::_($kind->textKey('COM_ALFA_FORM_LBL_ITEM_{KINDS}_ONLY')); ?></label>
                                    <select class="form-select form-select-sm" id="studio-<?php echo $kind->listName(); ?>-<?php echo $combinationId; ?>"
                                            name="<?php echo $base; ?>[<?php echo $kind->listName(); ?>][]" multiple size="<?php echo min(6, max(2, \count($methodList['methods']))); ?>">
                                        <?php foreach ($methodList['methods'] as $method) : ?>
                                            <option value="<?php echo (int) $method->id; ?>"<?php echo \in_array((int) $method->id, $methodList['ids'], true) ? ' selected' : ''; ?>><?php echo $view->escape((string) ($method->name ?? $method->id)); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if ($stockMessageFields) : ?>
                            <div class="form-vertical mt-2">
                                <?php foreach ($stockMessageFields as $descriptor) : ?>
                                    <?php echo $renderText($descriptor->name, 'combo-logistics'); ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                </div>
            </div>
        </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php // Pricing?>
    <?php echo HTMLHelper::_('uitab.addTab', 'combinationStudioTabs', 'combo-pricing', $tabTitle('COM_ALFA_TAB_ITEM_PRICING', 'combo-pricing')); ?>
        <div class="studio-section">
            <p class="studio-hint"><?php echo Text::_('COM_ALFA_COMBINATION_PRICES_DESC'); ?></p>
            <?php if ($rulesForm !== null) : ?>
                <?php if (isset($ownLanguages['discount_rules'])) : ?>
                    <div data-own-value><?php echo $rulesForm->renderField('discount_rules'); ?><?php echo $ownNote('discount_rules', 'combo-pricing', false); ?></div>
                <?php else : ?>
                    <?php echo $rulesForm->renderField('discount_rules'); ?>
                <?php endif; ?>
            <?php endif; ?>
            <?php echo AlfapricesField::renderPrices(
                controlBase: 'jform[combination_prices][' . $combinationId . ']',
                rows: (array) ($combination->price_rows ?? []),
                showModify: true,
                itemId: (int) $combination->item_id,
                combinationId: $combinationId,
            ); ?>
        </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php // Media: the variant's own gallery, as the product's Images tab draws its own?>
    <?php if ($galleryForm !== null) : ?>
        <?php echo HTMLHelper::_('uitab.addTab', 'combinationStudioTabs', 'combo-media', $tabTitle('COM_ALFA_MEDIA_TAB_ITEM_LABEL', 'combo-media')); ?>
            <div class="row">
                <?php echo $galleryForm->renderField('medias'); ?>
            </div>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>
    <?php endif; ?>

    <?php // Downloads: inherited item files + this variant's own?>
    <?php echo HTMLHelper::_('uitab.addTab', 'combinationStudioTabs', 'combo-downloads', Text::_('COM_ALFA_TAB_ITEM_DOWNLOADS')); ?>
        <?php
        $allDownloads = $locDb->setQuery(
            $locDb->getQuery(true)
                ->select('*')
                ->from($locDb->quoteName('#__alfa_item_downloads'))
                ->where($locDb->quoteName('item_id') . ' = ' . (int) $item->id)
                ->order($locDb->quoteName('ordering') . ' ASC, ' . $locDb->quoteName('id') . ' ASC'),
        )->loadObjectList() ?: [];
        $inheritedDownloads = array_values(array_filter($allDownloads, static fn ($d) => empty($d->combination_id)));
        $ownDownloads = array_values(array_filter($allDownloads, static fn ($d) => (int) $d->combination_id === (int) $combination->id));
        ?>
        <div class="studio-section" id="combination-downloads"
             data-item-id="<?php echo (int) $item->id; ?>"
             data-combination-id="<?php echo (int) $combination->id; ?>">

            <?php if ($inheritedDownloads) : ?>
                <h5><?php echo Text::_('COM_ALFA_DOWNLOADS_INHERITED'); ?></h5>
                <p class="studio-hint"><?php echo Text::_('COM_ALFA_DOWNLOADS_INHERITED_DESC'); ?></p>
                <ul class="list-unstyled mb-3">
                    <?php foreach ($inheritedDownloads as $download) : ?>
                        <li class="text-muted">
                            <?php echo $view->escape($download->title ?: $download->display_filename); ?>
                            <small>(<?php echo $view->escape($download->display_filename); ?>)</small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <h5><?php echo Text::_('COM_ALFA_DOWNLOADS_OWN'); ?></h5>
            <p class="studio-hint"><?php echo Text::_('COM_ALFA_DOWNLOADS_OWN_DESC'); ?></p>
            <?php if (!$ownDownloads) : ?>
                <p class="text-muted"><?php echo Text::_('COM_ALFA_DOWNLOADS_NONE'); ?></p>
            <?php else : ?>
                <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr>
                        <th><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_TITLE'); ?></th>
                        <th><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_FILE'); ?></th>
                        <th class="w-10"><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_MAX'); ?></th>
                        <th class="w-10"><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_DAYS'); ?></th>
                        <th class="w-10"><?php echo Text::_('JSTATUS'); ?></th>
                        <th class="w-25"><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_ACTIONS'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($ownDownloads as $download) : ?>
                        <?php $rowName = 'jform[item_downloads][' . (int) $download->id . ']'; ?>
                        <tr data-download-id="<?php echo (int) $download->id; ?>">
                            <td>
                                <input type="hidden" name="<?php echo $rowName; ?>[combination_id]" value="<?php echo (int) $combination->id; ?>">
                                <input type="text" class="form-control form-control-sm" name="<?php echo $rowName; ?>[title]"
                                       value="<?php echo $view->escape((string) $download->title); ?>">
                            </td>
                            <td>
                                <span class="d-block text-truncate" style="max-width:180px;"><?php echo $view->escape((string) $download->display_filename); ?></span>
                            </td>
                            <td><input type="number" min="0" class="form-control form-control-sm" name="<?php echo $rowName; ?>[max_downloads]" value="<?php echo (int) $download->max_downloads; ?>"></td>
                            <td><input type="number" min="0" class="form-control form-control-sm" name="<?php echo $rowName; ?>[days_valid]" value="<?php echo (int) $download->days_valid; ?>"></td>
                            <td>
                                <select class="form-select form-select-sm" name="<?php echo $rowName; ?>[state]">
                                    <option value="1" <?php echo (int) $download->state === 1 ? 'selected' : ''; ?>><?php echo Text::_('JPUBLISHED'); ?></option>
                                    <option value="0" <?php echo (int) $download->state !== 1 ? 'selected' : ''; ?>><?php echo Text::_('JUNPUBLISHED'); ?></option>
                                </select>
                            </td>
                            <td class="text-nowrap">
                                <label class="btn btn-sm btn-outline-secondary mb-0">
                                    <?php echo Text::_('COM_ALFA_DOWNLOADS_REPLACE_FILE'); ?>
                                    <input type="file" class="d-none" data-action="replace">
                                </label>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-action="delete">
                                    <?php echo Text::_('JACTION_DELETE'); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>

            <div class="row g-2 align-items-end mt-1">
                <div class="col-md-4">
                    <label class="form-label" for="combo-download-file"><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_FILE'); ?></label>
                    <input type="file" class="form-control" id="combo-download-file">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="combo-download-title"><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_TITLE'); ?></label>
                    <input type="text" class="form-control" id="combo-download-title"
                           placeholder="<?php echo Text::_('COM_ALFA_DOWNLOADS_TITLE_PLACEHOLDER'); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="combo-download-max"><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_MAX'); ?></label>
                    <input type="number" min="0" value="0" class="form-control" id="combo-download-max">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="combo-download-days"><?php echo Text::_('COM_ALFA_DOWNLOADS_COL_DAYS'); ?></label>
                    <input type="number" min="0" value="0" class="form-control" id="combo-download-days">
                </div>
                <div class="col-12">
                    <button type="button" class="btn btn-success" id="combo-download-upload">
                        <?php echo Text::_('COM_ALFA_DOWNLOADS_UPLOAD_BUTTON'); ?>
                    </button>
                    <small class="text-muted ms-2">
                        <?php echo Text::sprintf('COM_ALFA_DOWNLOADS_MAX_UPLOAD_HINT', ini_get('upload_max_filesize')); ?>
                        <?php echo Text::_('COM_ALFA_DOWNLOADS_LIMITS_HINT'); ?>
                    </small>
                </div>
            </div>
        </div>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.endTabSet'); ?>

</div>
