<?php
/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaLimits;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

// Stock column: every figure comes from the stock records, read once for the
// whole grid. A combination that tracks stock gets an input only when a single
// figure can express its stock (one enabled location, stock held nowhere else);
// the input posts back with the figure it was rendered with, so an untouched
// figure moves nothing on save. Otherwise the cell is a read-only summary that
// opens the Studio on its Stock tab, where stock is edited per location; each
// location's figure under it opens the Studio at that location's box. Each row's
// cell is drawn by the layout combinations.quickstock, as the items list's stock
// window draws it.
$stockDb = Factory::getContainer()->get('DatabaseDriver');
$stockByCombination = ItemFieldsAdminHelper::combinationStockByLocation(itemId: (int) $this->item->id);
$enabledLocationIds = LocationPolicy::enabledIds(db: $stockDb);
$stockLocationTitles = KeyedColumn::read(
    db: $stockDb,
    query: $stockDb->getQuery(true)
        ->select($stockDb->quoteName(['id', 'title']))
        ->from($stockDb->quoteName('#__alfa_inventory_locations')),
    key: 'id',
    column: 'title',
);
$itemStockTracking = $this->item->manage_stock ?? null;

/**
 * The item's field layer: three sections, each a list with its own action in
 * its header. A field's role comes from where it is used, not from a flag.
 *
 *   VARIATIONS    Generate (popup: pick pool values, cross-combine, additive
 *                 and idempotent) plus the grid with inline quick-edits,
 *                 per-value filters and bulk actions. Per-variant edits open
 *                 the field action popup.
 *   OPTIONS       Cart-line modifiers: offered values with an optional price
 *                 delta, saved via AJAX. Dimension fields are not listed here.
 *   INFORMATIONAL The item's descriptive values (specs / catalog filters),
 *                 saved via AJAX.
 *
 * Category scope decides eligibility; the definition order applies throughout.
 */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useStyle('com_alfa.combinations')
    ->useScript('com_alfa.combinations')
    // The per-row name override reuses MultilingualTextField's flag-pin chrome
    // (.ml-field-stack / .ml-field-item / .ml-field-flag).
    ->useStyle('com_alfa.multilingual-fields')
    // An empty name in another language shows the default language's name of the variant, kept live as it is typed.
    ->useScript('com_alfa.multilingual-fields')
    // The grid filters reuse core's fancy multiselect (choices.js with
    // search), the same component joomla.form.field.list-fancy-select renders.
    ->useScript('webcomponent.field-fancy-select')
    // Field-plugin action buttons open the action page (Alfa.openAction).
    ->useScript('com_alfa.actions')
    // Per-field visibility (ShowOn) builder, rendered in a lazy popup.
    ->useStyle('com_alfa.showon-builder')
    ->useScript('com_alfa.showon-builder')
    // Drag-to-reorder handles for the option + variation lists (vendored).
    ->useScript('com_alfa.sortable')
    // The popups of this screen (the unsaved-changes guard, a refusal, the bulk questions): the administrator's own.
    ->useScript('com_alfa.dialogs');

// A field's "New value" in the Generate, Options and Specifications popups (layout itemfield.newvalue), for a user who
// may edit item fields, as the button itself.
if (AlfaHelper::can(section: 'itemfields', action: 'edit')) {
    $wa->useScript('com_alfa.field-new-value');
}

Text::script('COM_ALFA_COMBINATION_DIRTY_TITLE');
Text::script('COM_ALFA_COMBINATION_DIRTY_GUARD');
Text::script('COM_ALFA_COMBINATION_DIRTY_CHANGED');
Text::script('COM_ALFA_COMBINATION_DIRTY_ROW');
Text::script('COM_ALFA_COMBINATION_DIRTY_ROW_FIELD');
Text::script('COM_ALFA_COMBINATION_DIRTY_ROW_ADDED');
Text::script('COM_ALFA_COMBINATION_DIRTY_ROW_REMOVED');
Text::script('COM_ALFA_COMBINATION_DIRTY_ORDER');
Text::script('COM_ALFA_COMBINATION_DIRTY_LANGUAGE');
Text::script('COM_ALFA_COMBINATION_DIRTY_OTHER');
Text::script('JACTION_DELETE');
Text::script('COM_ALFA_COMBINATION_DIRTY_SAVE_NOW');
Text::script('COM_ALFA_COMBINATION_NAV_DIRTY');
Text::script('COM_ALFA_COMBI_REFUSED_TITLE');
Text::script('JCLOSE');
Text::script('COM_ALFA_TAB_ITEM_COMBINATIONS');
Text::script('JCANCEL');
Text::script('COM_ALFA_COMBI_GENERATE_NONE');
Text::script('COM_ALFA_COMBI_BULK_STOCK_PROMPT');
Text::script('COM_ALFA_COMBI_BULK_STOCK');
Text::script('COM_ALFA_COMBI_BULK_STOCK_TITLE');
Text::script('COM_ALFA_COMBI_BULK_STOCK_NONE_TRACKED');
Text::script('COM_ALFA_COMBI_BULK_STOCK_NO_LOCATION');
Text::script('COM_ALFA_COMBI_BULK_STOCK_EMPTY');
Text::script('COM_ALFA_ITEM_COMBINATIONS_STOCK');
Text::script('COM_ALFA_COMBI_BULK_DELETE_CONFIRM');
// The popups' titles and actions: the bulk delete, a refused delete, leaving a variant with unsaved changes.
Text::script('COM_ALFA_COMBI_BULK_DELETE_TITLE');
Text::script('COM_ALFA_COMBI_DELETE_REFUSED_TITLE');
Text::script('COM_ALFA_COMBINATION_NAV_DIRTY_TITLE');
Text::script('COM_ALFA_COMBINATION_NAV_DIRTY_GO');
Text::script('COM_ALFA_SHOWON_BADGE_CUSTOM');
Text::script('COM_ALFA_SHOWON_BADGE_GLOBAL');
Text::script('COM_ALFA_SHOWON_BADGE_INVALID');
Text::script('COM_ALFA_SHOWON_ALWAYS');
Text::script('COM_ALFA_SHOWON_SET');
Text::script('COM_ALFA_SHOWON_EDIT');
Text::script('COM_ALFA_MEDIA_MIME_NOT_SUPPORTED');
Text::script('COM_ALFA_MEDIA_FILE_TOO_LARGE');

// A file picked in a variant's Image cell is checked as the Images tab checks one, before the form keeps it for its
// Save: the shop's image types and the server's upload limit.
$this->getDocument()->addScriptOptions('com_alfa.mimes', MediaHelper::resolveAllowedMimes(ComponentHelper::getParams('com_alfa')->get('media_mime')));
$this->getDocument()->addScriptOptions('com_alfa.maxUploadSize', MediaLimits::upload());

$combinations = is_array($this->itemCombinations ?? null) ? $this->itemCombinations : [];
$descriptors = is_array($this->combinationOverrideFields ?? null) ? $this->combinationOverrideFields : [];
$allFields = is_array($this->itemFieldsData ?? null) ? $this->itemFieldsData : [];


// Every field is uniform: variations come from choice (non-informational)
// fields, informational fields carry specs. A field's plugin adds Configure
// actions on the rows it cares about (variation/option), no separate section.
$choiceFields = array_values(array_filter(
    $allFields,
    static fn ($f) => (int) $f->informational !== 1 && !empty($f->values),
));
$infoFields = array_values(array_filter(
    $allFields,
    static fn ($f) => (int) $f->informational === 1 && !empty($f->values),
));

// The dimension set of the EXISTING combinations (empty = free choice).
$comboFieldIds = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::getCombinationFieldIds(
    itemId: (int) $this->item->id,
);

// Filters only make sense over the dimensions actually in use; options only
// over choice fields NOT serving as dimensions.
$filterFields = array_values(array_filter(
    $choiceFields,
    static fn ($f) => in_array((int) $f->id, $comboFieldIds, true),
));
$optionFields = array_values(array_filter(
    $choiceFields,
    static fn ($f) => !in_array((int) $f->id, $comboFieldIds, true),
));

// Fields that may still seed new rows. A retired one (unpublished, or scoped
// away from this item's categories) is kept above so its saved rows keep
// rendering; it just never feeds the generator again.
$liveChoiceFields = array_values(array_filter($choiceFields, static fn ($f) => empty($f->retired)));

// An unpublished value stays in the pool only while a saved row still points at
// it, so labels resolve without the picker offering it to anybody else.
$poolValues = static fn ($field): array => array_values(array_filter(
    (array) $field->values,
    static fn ($value) => empty($value->retired) || !empty($value->in_use),
));

// The three sections below are fed entirely by item fields. When a section has
// none, it explains itself and offers the way out (see layouts/combinations/empty).
// The tour is only offered when it actually exists in this install.
$fieldsTour = (bool) (\Alfa\Component\Alfa\Administrator\Helper\SetupHelper::tourAvailability(
    ['com_alfa.item-fields'],
)['com_alfa.item-fields'] ?? null);

$emptyPanel = static function (string $message, bool $link = true) use ($fieldsTour): void {
    echo \Joomla\CMS\Layout\LayoutHelper::render(
        'combinations.empty',
        ['message' => $message, 'tour' => $fieldsTour, 'link' => $link],
        null,
        ['component' => 'com_alfa', 'client' => 1],
    );
};

// Fields actually PRESENT on this item: those that contribute values here as a
// variant dimension, an option row or an informational pick. Drives the ShowOn
// dangling check (a rule gating on a field NOT present reads as "Always shown"),
// from data already loaded: no extra query.
$presentFieldIds = [];

foreach ($allFields as $eligibleField) {
    if (
        !empty($eligibleField->option_rows)
        || !empty($eligibleField->selected_value_ids)
        || in_array((int) $eligibleField->id, $comboFieldIds, true)
    ) {
        $presentFieldIds[] = (int) $eligibleField->id;
    }
}

// Per-field visibility (ShowOn): state + human summary for options + informational
// fields (the non-variant ShowOn targets), rendered inline at the group-header edge.

// Field role + render-order rank, so the badge can flag a rule that gates on a
// LATER or informational field (forward-only). Built from data already loaded:
// no extra query.
$fieldRoleRank = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::fieldRoleRank(
    fields: $allFields,
    comboFieldIdSet: array_fill_keys($comboFieldIds, true),
);

$showonDisplay = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::getShowonDisplay(
    itemId: (int) $this->item->id,
    fields: array_merge($optionFields, $infoFields),
    allFields: $allFields,
    presentFieldIds: $presentFieldIds,
    roleRank: $fieldRoleRank,
);

$requiredOverrides = \Alfa\Component\Alfa\Administrator\Helper\FieldParams::getItemAll((int) $this->item->id);

// Per-item REQUIRED override: '' inherits the field's global flag; the
// buyer cannot add to cart until every effective-required field is answered.
$requiredControl = static function ($field) use ($requiredOverrides): string {
    $fieldId = (int) $field->id;
    $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $override = (string) (($requiredOverrides[$fieldId] ?? null)?->get('required', '') ?? '');
    $globalTxt = Text::_(!empty($field->required) ? 'JYES' : 'JNO');

    return '<span class="required-control me-2" title="' . $esc(Text::_('COM_ALFA_FIELD_REQUIRED_TIP')) . '">'
        . '<select class="form-select form-select-sm w-auto d-inline-block" name="jform[field_required][' . $fieldId . ']">'
        . '<option value=""' . ($override === '' ? ' selected' : '') . '>' . $esc(Text::sprintf('COM_ALFA_FIELD_REQUIRED_INHERIT', $globalTxt)) . '</option>'
        . '<option value="1"' . ($override === '1' ? ' selected' : '') . '>' . $esc(Text::_('COM_ALFA_FIELD_REQUIRED_YES')) . '</option>'
        . '<option value="0"' . ($override === '0' ? ' selected' : '') . '>' . $esc(Text::_('COM_ALFA_FIELD_REQUIRED_NO')) . '</option>'
        . '</select></span>';
};

$showonControl = static function ($field) use ($showonDisplay): string {
    $fieldId = (int) $field->id;
    $info    = $showonDisplay[$fieldId] ?? ['state' => 'none', 'summary' => ''];
    $state   = $info['state'];
    $summary = (string) $info['summary'];
    $esc     = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

    // The badge text comes from the state; its colour + the badge/summary
    // visibility are driven by [data-showon-state] in CSS, so a JS save just sets
    // the state + text (no class juggling).
    $badgeText = $state === 'set'
        ? Text::_('COM_ALFA_SHOWON_BADGE_CUSTOM')
        : ($state === 'inherited'
            ? Text::_('COM_ALFA_SHOWON_BADGE_GLOBAL')
            : ($state === 'invalid' ? Text::_('COM_ALFA_SHOWON_BADGE_INVALID') : ''));

    return '<span class="showon-control" data-showon-control data-showon-state="' . $state . '">'
        . '<span class="showon-badge" data-showon-badge>' . $esc($badgeText) . '</span>'
        . '<span class="showon-summary" data-showon-summary>' . $esc($summary !== '' ? $summary : Text::_('COM_ALFA_SHOWON_ALWAYS')) . '</span>'
        . '<button type="button" class="btn btn-sm btn-link p-0 showon-edit" data-showon-open data-field-id="' . $fieldId . '"'
        . ' title="' . $esc(Text::_('COM_ALFA_SHOWON_BTN_TITLE')) . '">'
        . '<span class="icon-pencil-2" aria-hidden="true"></span> '
        . '<span data-showon-edit-label>' . $esc(Text::_($state === 'none' ? 'COM_ALFA_SHOWON_SET' : 'COM_ALFA_SHOWON_EDIT')) . '</span>'
        . '</button>'
        . '</span>';
};
$isOptionField = static fn ($field): bool => !empty($field->option_rows);

// Content languages + flags for the per-row name override, resolved ONCE for
// the whole grid (same source as MultilingualTextField, so the inputs match the
// form above them).
$contentLanguages = [];

foreach (\Joomla\CMS\Language\LanguageHelper::getLanguages('lang_code') as $languageCode => $languageInfo) {
    $contentLanguages[] = [
        'suffix' => strtolower(str_replace('-', '_', (string) $languageCode)),
        'img' => !empty($languageInfo->image)
            ? \Joomla\CMS\Uri\Uri::root() . 'media/mod_languages/images/' . $languageInfo->image . '.gif'
            : null,
        'sef' => (string) ($languageInfo->sef ?? ''),
        'title' => (string) ($languageInfo->title_native ?? $languageCode),
    ];
}

$singleLanguage = \count($contentLanguages) <= 1;

// Per-language name override: quick-editable here so a variant can be retitled
// without opening the Studio. NOT the derived label beside it: a typed name
// REPLACES the whole product title for this variant on the storefront, the cart
// and frozen order lines. Blank inherits the item's own name.
//
// Its OWN column, always visible: the same standing every other editable cell
// in this grid has. Costs no query: the translations are already loaded for the
// override chips.
//
// COLLAPSED to the default content language (the first, as MultilingualTextField
// resolves it) so a row stays one line high; the other languages are rendered
// alongside and revealed by CSS :focus-within the moment the cell is edited. A
// row that already holds a non-default override renders expanded: an override
// nobody can see is worse than a tall row.
$nameControl = static function ($combination) use ($contentLanguages, $singleLanguage): string {
    $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $base = 'jform[combinations][' . (int) $combination->id . ']';
    $tip = $esc(Text::_('COM_ALFA_COMBINATION_NAME_TIP'));
    $inherit = $esc(Text::_('COM_ALFA_COMBINATION_OVR_INHERIT'));
    $valueFor = static fn (array $lang): string => (string) ($combination->translations[$lang['suffix']]['name'] ?? '');
    $items = '';

    // Any secondary-language override pins the cell open.
    $expanded = false;

    foreach (\array_slice($contentLanguages, 1) as $secondary) {
        $expanded = $expanded || $valueFor($secondary) !== '';
    }

    // An empty name shows faintly what a visitor of its language reads: in another language the default language's
    // name of the variant while it has one, else the product's own name (the inherit note); the box stays empty.
    $defaultSuffix = \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::getDefaultLanguageTag();
    $defaultName = $valueFor(['suffix' => $defaultSuffix]);

    foreach ($contentLanguages as $index => $language) {
        $isDefault = $language['suffix'] === $defaultSuffix;
        $placeholder = !$isDefault && $defaultName !== '' ? $esc($defaultName) : $inherit;
        $items .= '<div class="ml-field-item' . ($index > 0 ? ' is-secondary' : '') . '">'
            . '<input type="text" class="form-control form-control-sm" title="' . $tip . '"'
            . ' name="' . $base . '[name_' . $language['suffix'] . ']"'
            . ' value="' . $esc($valueFor($language)) . '"'
            . ' placeholder="' . $placeholder . '"'
            . ($isDefault ? ' data-ml-default' : ' data-ml-fallback="' . $inherit . '"') . '>';

        if (!$singleLanguage) {
            $items .= $language['img'] !== null
                ? '<img class="ml-field-flag" src="' . $esc($language['img']) . '"'
                    . ' alt="' . $esc($language['sef']) . '" title="' . $esc($language['title']) . '">'
                : '<span class="ml-field-flag ml-field-flag--text">' . $esc($language['sef']) . '</span>';
        }

        $items .= '</div>';
    }

    return '<div class="ml-field-stack variant-name" data-variant-name'
        . ($expanded ? ' data-expanded' : '') . '>' . $items . '</div>';
};

// Value ids actually USED by the existing combinations; the filters offer
// only those (a value with no combination cannot match anything).
$usedValueIds = [];

foreach ($combinations as $usedCombination) {
    foreach ((array) ($usedCombination->value_ids ?? []) as $usedValueId) {
        $usedValueIds[(int) $usedValueId] = true;
    }
}

// Operation cycler: ONE button in front of the amount showing the CURRENT
// operation; clicking cycles + -> - -> +% -> -% (stored in the hidden input).
$opCycle = static fn (string $name, ?string $current): string => \Alfa\Component\Alfa\Administrator\Helper\CycleButton::operation(name: $name, current: $current);

// Generic value cycler (same chrome as op-cycle): a prefix button that walks a
// fixed value->label map, here the net/gross base of an option's amount.
$cycle = static fn (string $name, ?string $current, array $options, string $extra = ''): string => \Alfa\Component\Alfa\Administrator\Helper\CycleButton::values(
    name: $name,
    current: $current,
    options: $options,
    extra: $extra,
);

// Default start/final target for a NEW option amount (global config).
$adjustTargetDefault = \Joomla\CMS\Component\ComponentHelper::getParams('com_alfa')->get('combination_adjust_target', 'final');
$adjustTargetDefault = in_array($adjustTargetDefault, ['start', 'final'], true) ? $adjustTargetDefault : 'final';

// Live final-price preview for the quick edit: the item's any-context pricing
// coefficients (final = a*net + b) + its base net price, computed ONCE here, with one
// more set for each discount rules switch the variants hold. The grid derives each
// row's final CLIENT-SIDE (no per-row server cost).
$priceCoef = \Alfa\Component\Alfa\Administrator\Field\AlfapricesField::gridCoefficients(itemId: (int) $this->item->id, combinations: $combinations);

\Joomla\CMS\Factory::getApplication()->getDocument()->addScriptOptions('com_alfa.combinations.priceCoef', $priceCoef);

// Shared renderer for field-plugin action buttons (option/variation rows).
$actionButtonLayout = new \Joomla\CMS\Layout\FileLayout('actions.button', null, ['component' => 'com_alfa', 'client' => 1]);

// Each row's price cell: the layout the items list's price window draws its cells with too, read as Joomla reads a
// component's layouts (an administrator template's html/layouts/com_alfa override first).
$quickPriceLayout = new \Joomla\CMS\Layout\FileLayout('combinations.quickprice', null, ['component' => 'com_alfa', 'client' => 1]);

// Each row's stock cell: the layout the items list's stock window draws its cells with too.
$quickStockLayout = new \Joomla\CMS\Layout\FileLayout('combinations.quickstock', null, ['component' => 'com_alfa', 'client' => 1]);

// Each row's variant name and its SKU box: the layouts the items list's price and stock windows draw theirs with too
// (the SKU box also in the variant's Edit window).
$variantLayout = new \Joomla\CMS\Layout\FileLayout('combinations.variant', null, ['component' => 'com_alfa', 'client' => 1]);
$skuLayout = new \Joomla\CMS\Layout\FileLayout('combinations.sku', null, ['component' => 'com_alfa', 'client' => 1]);
// A variant's Edit window (the Studio), opened by its row's Edit button and by its label.
$studioSrc = fn (int $combinationId): string => $this::studioUrl(itemId: (int) $this->item->id, combinationId: $combinationId);
?>

<div class="row">
    <div class="col-lg-12">
        <fieldset id="fieldset-combinations" class="options-form">
            <legend><?php echo Text::_('COM_ALFA_TAB_ITEM_COMBINATIONS_GRID'); ?></legend>
            <p class="text-muted small"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_HELP'); ?></p>

            <input type="hidden" name="jform[deleted_combination_ids]" id="deleted-combination-ids" value="">

            <div class="combi-tools" data-field-settings data-item-id="<?php echo (int) $this->item->id; ?>">

                <!-- Variations -->
                <?php // data-variations-panel: the stable anchor the product tour highlights,
                      // matching data-options-panel / data-info-panel on its siblings. ?>
                <div class="tools-panel with-head" data-variations-panel>
                    <div class="tools-head">
                        <span class="tools-caption"><?php echo Text::_('COM_ALFA_COMBI_SECTION_VARIATIONS'); ?></span>
                        <div class="tools-actions">
                            <?php if ($combinations && $filterFields) : ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-combi-filter-toggle aria-expanded="false">
                                    <span class="icon-search" aria-hidden="true"></span> <?php echo Text::_('COM_ALFA_COMBI_FILTER_TOGGLE'); ?>
                                </button>
                            <?php endif; ?>
                            <?php if ($combinations) : ?>
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-secondary dropdown-toggle"
                                            data-bs-toggle="dropdown" aria-expanded="false" data-bulk-trigger disabled>
                                        <?php echo Text::_('COM_ALFA_COMBI_BULK'); ?> <span class="badge bg-primary" data-bulk-count hidden>0</span>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><button type="button" class="dropdown-item" data-bulk-state="1"><?php echo Text::_('COM_ALFA_COMBINATIONS_BULK_ENABLED'); ?></button></li>
                                        <li><button type="button" class="dropdown-item" data-bulk-state="0"><?php echo Text::_('COM_ALFA_COMBINATIONS_BULK_DISABLED'); ?></button></li>
                                        <?php // The window's boxes: one per enabled stock location, named (one, labelled plainly, on a shop with one). ?>
                                        <li><button type="button" class="dropdown-item" data-bulk-stock
                                                    data-bulk-stock-locations="<?php echo $this->escape(json_encode(array_map(
                                                        static fn (int $id): array => ['id' => $id, 'title' => (string) ($stockLocationTitles[$id] ?? ('#' . $id))],
                                                        $enabledLocationIds,
                                                    ), JSON_UNESCAPED_UNICODE)); ?>"><?php echo Text::_('COM_ALFA_COMBI_BULK_STOCK'); ?></button></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><button type="button" class="dropdown-item text-danger" data-bulk-delete><?php echo Text::_('JACTION_DELETE'); ?></button></li>
                                    </ul>
                                </div>
                            <?php endif; ?>
                            <?php if ($liveChoiceFields) : ?>
                                <button type="button" class="btn btn-sm btn-primary"
                                        data-bs-toggle="modal" data-bs-target="#combinationGeneratorModal">
                                    <span class="icon-cog" aria-hidden="true"></span> <?php echo Text::_('COM_ALFA_COMBI_GENERATE'); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!$choiceFields && !$combinations) : ?>
                        <?php $emptyPanel(Text::_('COM_ALFA_COMBI_VARIATIONS_EMPTY')); ?>
                    <?php elseif (!$liveChoiceFields && $combinations) : ?>
                        <?php // Rows survive their field: say why Generate is gone. ?>
                        <p class="tools-hint mb-3"><?php echo Text::_('COM_ALFA_COMBI_VARIATIONS_RETIRED'); ?></p>
                    <?php endif; ?>

                    <?php if ($combinations && $filterFields) : ?>
                        <!-- "Show only" filter: collapsed until toggled from the header. -->
                        <div class="tools-subpanel" data-combi-filters hidden>
                            <div class="filter-selects">
                                <?php foreach ($filterFields as $filterField) : ?>
                                    <?php
                                    // Offer ONLY values that exist in the grid.
                                    $usedValues = array_values(array_filter(
                                        $poolValues($filterField),
                                        static fn ($v) => isset($usedValueIds[(int) $v->id]),
                                    ));

                                    if (!$usedValues) {
                                        continue;
                                    }
                                    ?>
                                    <div class="filter-select" data-filter-field>
                                        <label class="tools-label" for="combi-filter-<?php echo (int) $filterField->id; ?>"><?php echo $this->escape($filterField->display_name); ?></label>
                                        <joomla-field-fancy-select>
                                            <select multiple data-filter-select id="combi-filter-<?php echo (int) $filterField->id; ?>">
                                                <?php foreach ($usedValues as $poolValue) : ?>
                                                    <option value="<?php echo (int) $poolValue->id; ?>"><?php echo $this->escape($poolValue->display_name); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </joomla-field-fancy-select>
                                    </div>
                                <?php endforeach; ?>
                                <button type="button" class="btn btn-sm btn-secondary" data-filter-clear hidden>
                                    <?php echo Text::_('COM_ALFA_COMBI_FILTER_CLEAR'); ?>
                                </button>
                            </div>
                            <p class="tools-hint mb-0" data-filter-empty hidden><?php echo Text::_('COM_ALFA_COMBI_NO_MATCH'); ?></p>
                        </div>

                    <?php endif; ?>

                    <?php if (!$combinations) : ?>
                        <?php // Same quiet empty state as Options and Info - no alert box: the
                              // action that fixes it (Generate) is already in this panel's head. ?>
                        <div class="tools-empty">
                            <p class="tools-hint mb-0"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_EMPTY'); ?></p>
                        </div>
                    <?php else : ?>
                        <?php // Only the table scrolls sideways on a narrow screen, not the page. Its columns take no fixed
                              // share of the width: each takes what its cells need, the room left going to the cells
                              // that use it (the stock, the price), so from 1280 wide the table fits its panel
                              // (combinations.css: boxes fill their column, headings and price parts wrap). ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 combinations">
                                <thead>
                                <tr>
                                    <th class="w-1"></th>
                                    <th class="combi-control"><input type="checkbox" class="form-check-input" id="combi-select-all" aria-label="<?php echo $this->escape(Text::_('JGLOBAL_CHECK_ALL')); ?>" data-select-all></th>
                                    <?php // The two controls of a row, beside its selection as in Joomla's lists: an icon over each, its
                                          // word for a screen reader and in its tip. The house marks the variant the product page
                                          // opens with, as Joomla's Menus mark the page the site opens with. ?>
                                    <th class="combi-control" title="<?php echo $this->escape(Text::_('COM_ALFA_COMBI_DEFAULT_HEADING')); ?>">
                                        <span class="icon-home" aria-hidden="true"></span>
                                        <span class="visually-hidden"><?php echo Text::_('COM_ALFA_COMBI_DEFAULT_HEADING'); ?></span>
                                    </th>
                                    <th class="combi-control" title="<?php echo $this->escape(Text::_('JSTATUS')); ?>">
                                        <span class="icon-publish" aria-hidden="true"></span>
                                        <span class="visually-hidden"><?php echo Text::_('JSTATUS'); ?></span>
                                    </th>
                                    <th class="variant-image-cell"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_IMAGE'); ?></th>
                                    <th>
                                        <?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT'); ?>
                                        <?php // Said once for the column: the tags under a variant are what it holds of its own. ?>
                                        <span class="icon-info-circle quick-info" aria-hidden="true"
                                              title="<?php echo $this->escape(Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT_DESC')); ?>"></span>
                                        <span class="visually-hidden"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT_DESC'); ?></span>
                                    </th>
                                    <th>
                                        <?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_NAME'); ?>
                                        <span class="icon-info-circle quick-info" aria-hidden="true"
                                              title="<?php echo $this->escape(Text::_('COM_ALFA_COMBINATION_NAME_TIP')); ?>"></span>
                                    </th>
                                    <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></th>
                                    <th>
                                        <?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK'); ?>
                                        <?php // Said once for the column: each variant's card opens its stock, where it is changed. ?>
                                        <span class="icon-lock quick-info" aria-hidden="true"
                                              title="<?php echo $this->escape(Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK_LOCKED_DESC')); ?>"></span>
                                        <span class="visually-hidden"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK_LOCKED_DESC'); ?></span>
                                    </th>
                                    <th>
                                        <?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_ADJUST'); ?>
                                        <span class="icon-info-circle quick-info" aria-hidden="true"
                                              title="<?php echo $this->escape(Text::_('COM_ALFA_ITEM_COMBINATIONS_QUICK_ANYCONTEXT_DESC')); ?>"></span>
                                    </th>
                                    <th class="text-end"></th>
                                </tr>
                                </thead>
                                <tbody data-sortable-combinations>
                                <?php foreach ($combinations as $combination) :
                                    $combinationId = (int) $combination->id;
                                    $base = 'jform[combinations][' . $combinationId . ']';

                                    // What the variant holds of its own, counted as its Edit window's tabs count it.
                                    $own = ItemFieldsAdminHelper::ownValues(combination: $combination, descriptors: $descriptors);
                                    $mediaCount = $own['images'];
                                    $ownTab = '';

                                    // The tag of its own values opens the window on the first tab holding one; a name of its
                                    // own alone, above the tabs, leaves the window on its tab.
                                    foreach (['combo-general', 'combo-logistics', 'combo-pricing'] as $tab) {
                                        if ($ownTab === '' && \in_array($tab, array_column($own['fields'], 'tab'), true)) {
                                            $ownTab = $tab;
                                        }
                                    }
                                    ?>
                                    <tr data-combination-id="<?php echo $combinationId; ?>"<?php echo (int) ($combination->manage_stock ?? $itemStockTracking ?? 0) === 1 ? ' data-keeps-stock' : ''; ?> data-values="<?php echo $this->escape($combination->signature); ?>" data-tuple="<?php echo implode('-', array_map('intval', (array) ($combination->value_ids ?? []))); ?>">
                                        <td class="text-center"><span class="sortable-handler" aria-hidden="true" title="<?php echo $this->escape(Text::_('COM_ALFA_DRAG_TO_REORDER')); ?>"><span class="icon-ellipsis-v"></span></span></td>
                                        <td class="combi-control"><input type="checkbox" class="form-check-input" id="combi-select-<?php echo $combinationId; ?>" aria-label="<?php echo $this->escape($combination->label); ?>" data-select-row></td>
                                        <td class="combi-control">
                                            <input type="radio" class="form-check-input" name="jform[combinations_default]"
                                                   value="<?php echo $combinationId; ?>" <?php echo (int) $combination->default_on === 1 ? 'checked' : ''; ?>
                                                   aria-label="<?php echo $this->escape(Text::sprintf('COM_ALFA_COMBI_DEFAULT_RADIO', $combination->label)); ?>">
                                        </td>
                                        <td class="combi-control">
                                            <?php // Joomla's published button (a green check, a grey cross) over the state the row posts, so
                                                  // it is never taken for the selection box beside it; combinations.js turns it. ?>
                                            <?php $published = (int) $combination->state === 1; ?>
                                            <input type="hidden" name="<?php echo $base; ?>[state]" value="<?php echo $published ? '1' : '0'; ?>" data-published-value>
                                            <button type="button" class="tbody-icon" data-published-toggle aria-pressed="<?php echo $published ? 'true' : 'false'; ?>"
                                                    title="<?php echo $this->escape(Text::_($published ? 'JLIB_HTML_UNPUBLISH_ITEM' : 'JLIB_HTML_PUBLISH_ITEM')); ?>"
                                                    data-title-on="<?php echo $this->escape(Text::_('JLIB_HTML_UNPUBLISH_ITEM')); ?>"
                                                    data-title-off="<?php echo $this->escape(Text::_('JLIB_HTML_PUBLISH_ITEM')); ?>">
                                                <span class="<?php echo $published ? 'icon-publish' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                                <span class="visually-hidden"><?php echo $this->escape(Text::sprintf('COM_ALFA_COMBI_STATE_LABEL', $combination->label)); ?></span>
                                            </button>
                                        </td>
                                        <td class="variant-image-cell">
                                            <?php // The variant's first image, which opens its window on the Images tab, or a drop zone whose
                                                  // file the product's form posts with its Save, stored then as the variant's image. ?>
                                            <?php echo LayoutHelper::render('combinations.image', [
                                                'combinationId' => $combinationId,
                                                'mediaCount'    => $mediaCount,
                                                'first'         => $combination->media_first ?? null,
                                                'label'         => (string) $combination->label,
                                            ], null, ['component' => 'com_alfa', 'client' => 1]); ?>
                                        </td>
                                        <td>
                                            <?php // The label opens the variant's Edit window, as a Joomla list's title opens its edit. ?>
                                            <?php echo $variantLayout->render(['combination' => $combination, 'badge' => false, 'open' => true]); ?>
                                            <?php // What it holds of its own, each tag opening the window on the tab that holds it; none
                                                  // when it follows the product in everything (the column's heading says so). ?>
                                            <?php $tags = array_values(array_filter([
                                                ['tab' => 'combo-pricing', 'words' => $own['prices'] ? Text::plural('COM_ALFA_COMBINATION_CHIP_PRICES', $own['prices']) : '', 'fields' => ''],
                                                ['tab' => 'combo-pricing', 'words' => $own['adjusts'] ? Text::plural('COM_ALFA_COMBINATION_CHIP_ADJUSTS', $own['adjusts']) : '', 'fields' => ''],
                                                ['tab' => 'combo-media', 'words' => $mediaCount ? Text::plural('COM_ALFA_COMBINATION_CHIP_IMAGES', $mediaCount) : '', 'fields' => ''],
                                                ['tab' => $ownTab, 'words' => $own['fields'] ? Text::plural('COM_ALFA_COMBINATION_CHIP_OVERRIDES', \count($own['fields'])) : '', 'fields' => implode(', ', array_column($own['fields'], 'label'))],
                                            ], static fn (array $tag): bool => $tag['words'] !== '')); ?>
                                            <?php if ($tags) : ?>
                                                <span class="variant-chips">
                                                    <?php foreach ($tags as $tag) : ?>
                                                        <button type="button" class="chip" data-open-edit data-open-tab="<?php echo $tag['tab']; ?>"
                                                                <?php echo $tag['fields'] !== '' ? 'title="' . $this->escape($tag['fields']) . '" aria-label="' . $this->escape($tag['words'] . ': ' . $tag['fields']) . '"' : ''; ?>><?php echo $this->escape($tag['words']); ?></button>
                                                    <?php endforeach; ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $nameControl($combination); ?></td>
                                        <td>
                                            <?php echo $skuLayout->render([
                                                'combination' => $combination,
                                                'base'        => $base,
                                                'placeholder' => (string) ($this->item->sku ?? ''),
                                            ]); ?>
                                        </td>
                                        <td>
                                            <?php echo $quickStockLayout->render([
                                                'combination'        => $combination,
                                                'itemTracking'       => $itemStockTracking,
                                                'unitStock'          => $stockByCombination[$combinationId] ?? [],
                                                'enabledLocationIds' => $enabledLocationIds,
                                                'locationTitles'     => $stockLocationTitles,
                                                'base'               => $base,
                                                'openEdit'           => true,
                                            ]); ?>
                                        </td>
                                        <td>
                                            <?php echo $quickPriceLayout->render([
                                                'combination'  => $combination,
                                                'itemId'       => (int) $this->item->id,
                                                'base'         => $base,
                                                'priceCoef'    => $priceCoef,
                                                'openEdit'     => true,
                                            ]); ?>
                                        </td>
                                        <td class="text-end">
                                            <?php // Two icon buttons of one size, named with the variant, in one group that never stacks. ?>
                                            <?php $editName = Text::sprintf('COM_ALFA_COMBI_EDIT_VARIANT', $combination->label); ?>
                                            <?php $deleteName = Text::sprintf('COM_ALFA_COMBI_DELETE_VARIANT', $combination->label); ?>
                                            <span class="combi-row-actions">
                                                <button type="button" class="btn btn-sm btn-primary" data-studio-open
                                                        data-src="<?php echo $studioSrc($combinationId); ?>"
                                                        data-label="<?php echo $this->escape($combination->label); ?>"
                                                        aria-label="<?php echo $this->escape($editName); ?>" title="<?php echo $this->escape($editName); ?>">
                                                    <span class="icon-edit" aria-hidden="true"></span>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-danger" data-combination-remove
                                                        aria-label="<?php echo $this->escape($deleteName); ?>" title="<?php echo $this->escape($deleteName); ?>">
                                                    <span class="icon-trash" aria-hidden="true"></span>
                                                </button>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Options -->
                <?php if (!$optionFields) : ?>
                    <div class="tools-panel with-head" data-options-panel>
                        <div class="tools-head">
                            <span class="tools-caption"><?php echo Text::_('COM_ALFA_COMBI_SECTION_OPTIONS'); ?></span>
                        </div>
                        <?php $emptyPanel(
                            $choiceFields
                                ? Text::_('COM_ALFA_COMBI_OPTIONS_EMPTY_ALL_DIMENSIONS')
                                : Text::_('COM_ALFA_COMBI_OPTIONS_EMPTY'),
                            !$choiceFields,
                        ); ?>
                    </div>
                <?php endif; ?>

                <?php if ($optionFields) : ?>
                    <div class="tools-panel with-head" data-options-panel>
                        <div class="tools-head">
                            <span class="tools-caption"><?php echo Text::_('COM_ALFA_COMBI_SECTION_OPTIONS'); ?></span>
                            <button type="button" class="btn btn-sm btn-primary tools-action"
                                    data-bs-toggle="modal" data-bs-target="#itemOptionsModal">
                                <span class="icon-options" aria-hidden="true"></span> <?php echo Text::_('COM_ALFA_COMBI_SET_OPTIONS'); ?>
                            </button>
                        </div>
                        <p class="tools-hint"><?php echo Text::_('COM_ALFA_COMBI_OPTIONS_HINT'); ?></p>

                        <input type="hidden" name="jform[deleted_option_value_ids]" id="deleted-option-value-ids" value="">

                        <?php $hasOptions = (bool) array_filter($optionFields, $isOptionField); ?>
                        <div class="settings-rows" data-options-list>
                            <?php foreach ($optionFields as $optionField) : ?>
                                <?php if (!$isOptionField($optionField)) {
                                    continue;
                                } ?>
                                <?php
                                // Value-pool lookup for labels; the rows themselves are iterated
                                // in their own per-item ordering (option_rows is loaded ORDER BY
                                // ordering), so a drag reorder is what drives the displayed order.
                                $optionValueById = [];

                                foreach ($poolValues($optionField) as $poolValue) {
                                    $optionValueById[(int) $poolValue->id] = $poolValue;
                                }
                                ?>
                                <div class="settings-group" data-field-group="<?php echo (int) $optionField->id; ?>">
                                    <div class="group-header d-flex justify-content-between align-items-center">
                                        <span class="group-head-label">
                                            <span class="sortable-handler group-drag" aria-hidden="true" title="<?php echo $this->escape(Text::_('COM_ALFA_DRAG_TO_REORDER')); ?>"><span class="icon-ellipsis-v"></span></span>
                                            <?php echo $this->escape($optionField->display_name); ?>
                                            <?php if (!empty($optionField->retired)) : ?>
                                                <span class="badge bg-secondary fw-normal ms-1"
                                                      title="<?php echo $this->escape(Text::_('COM_ALFA_COMBI_FIELD_RETIRED_DESC')); ?>"><?php echo Text::_('COM_ALFA_COMBI_FIELD_RETIRED'); ?></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <?php echo $requiredControl($optionField); ?>
                                            <?php echo $showonControl($optionField); ?>
                                        </span>
                                    </div>
                                    <input type="hidden" name="jform[field_order][]" value="<?php echo (int) $optionField->id; ?>">
                                    <div class="settings-group-rows" data-sortable-options>
                                    <?php foreach ($optionField->option_rows as $valueId => $optionRow) :
                                        $valueId = (int) $valueId;
                                        $poolValue = $optionValueById[$valueId] ?? null;

                                        if ($poolValue === null) {
                                            continue;
                                        }
                                        ?>
                                        <div class="settings-row" data-option-item="<?php echo $valueId; ?>">
                                            <span class="sortable-handler" aria-hidden="true" title="<?php echo $this->escape(Text::_('COM_ALFA_DRAG_TO_REORDER')); ?>"><span class="icon-ellipsis-v"></span></span>
                                            <span class="chip"><?php echo $this->escape($poolValue->display_name); ?></span>
                                            <span class="quick-adjust">
                                                <?php echo $opCycle('jform[options][' . $valueId . '][operation]', $optionRow->operation); ?>
                                                <input type="number" step="0.00000001" class="form-control form-control-sm row-amount"
                                                       name="jform[options][<?php echo $valueId; ?>][amount]"
                                                       value="<?php echo $optionRow->amount !== null ? $this->escape($optionRow->amount) : ''; ?>"
                                                       placeholder="-">
                                                <?php
                                                // Net/gross base for a fixed-amount delta. Defaults from the
                                                // global config; a percentage ignores it.
                                                echo $cycle(
                                                    'jform[options][' . $valueId . '][apply_on]',
                                                    in_array($optionRow->apply_on ?? '', ['start', 'final'], true) ? $optionRow->apply_on : $adjustTargetDefault,
                                                    ['final' => Text::_('COM_ALFA_PRICES_TARGET_GROSS'), 'start' => Text::_('COM_ALFA_PRICES_TARGET_NET')],
                                                );
                                                ?>
                                            </span>
                                            <?php
                                            // Field-plugin actions on THIS option row (scope 'option',
                                            // scope id = the option-values row id).
                                            foreach (\Alfa\Component\Alfa\Administrator\Helper\ActionRegistry::getItemFieldActions(
                                                field: $optionField,
                                                scope: 'option',
                                                scopeId: (int) $optionRow->id,
                                                itemId: (int) $this->item->id,
                                            ) as $optionAction) {
                                                echo $actionButtonLayout->render([
                                                    'action' => $optionAction,
                                                    'context' => 'itemfield',
                                                    'id' => (int) $optionField->id,
                                                    'data' => [
                                                        'scope' => 'option',
                                                        'scope_id' => (int) $optionRow->id,
                                                        'item_id' => (int) $this->item->id,
                                                    ],
                                                ]);
                                            }
                                            ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-option-remove
                                                    aria-label="<?php echo Text::_('JACTION_DELETE'); ?>">
                                                <span class="icon-trash" aria-hidden="true"></span>
                                            </button>
                                        </div>
                                    <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="tools-hint mb-0" data-options-empty <?php echo $hasOptions ? 'hidden' : ''; ?>><?php echo Text::_('COM_ALFA_COMBI_OPTIONS_NONE'); ?></p>
                    </div>
                <?php endif; ?>

                <!-- Informational -->
                <?php if (!$infoFields) : ?>
                    <div class="tools-panel with-head" data-info-panel>
                        <div class="tools-head">
                            <span class="tools-caption"><?php echo Text::_('COM_ALFA_COMBI_SECTION_INFO'); ?></span>
                        </div>
                        <?php $emptyPanel(Text::_('COM_ALFA_COMBI_INFO_EMPTY')); ?>
                    </div>
                <?php endif; ?>

                <?php if ($infoFields) : ?>
                    <div class="tools-panel with-head" data-info-panel>
                        <div class="tools-head">
                            <span class="tools-caption"><?php echo Text::_('COM_ALFA_COMBI_SECTION_INFO'); ?></span>
                            <button type="button" class="btn btn-sm btn-primary tools-action"
                                    data-bs-toggle="modal" data-bs-target="#itemInfoModal">
                                <span class="icon-info-circle" aria-hidden="true"></span> <?php echo Text::_('COM_ALFA_COMBI_SET_INFO'); ?>
                            </button>
                        </div>
                        <p class="tools-hint"><?php echo Text::_('COM_ALFA_COMBI_INFO_HINT'); ?></p>

                        <input type="hidden" name="jform[deleted_info_value_ids]" id="deleted-info-value-ids" value="">

                        <?php $hasInfo = (bool) array_filter($infoFields, static fn ($f) => !empty($f->selected_value_ids)); ?>
                        <div class="settings-rows" data-info-list>
                            <?php foreach ($infoFields as $infoField) : ?>
                                <?php if (empty($infoField->selected_value_ids)) {
                                    continue;
                                } ?>
                                <?php
                                // Value-pool lookup for labels; rows iterate in the item's
                                // own ordering (selected_value_ids is loaded ORDER BY ordering),
                                // so a drag reorder drives the displayed order. The hidden
                                // value-id per row carries that order to the item save.
                                $infoValueById = [];

                                foreach ($poolValues($infoField) as $poolValue) {
                                    $infoValueById[(int) $poolValue->id] = $poolValue;
                                }
                                ?>
                                <div class="settings-group" data-field-group="<?php echo (int) $infoField->id; ?>">
                                    <div class="group-header d-flex justify-content-between align-items-center">
                                        <span class="group-head-label">
                                            <span class="sortable-handler group-drag" aria-hidden="true" title="<?php echo $this->escape(Text::_('COM_ALFA_DRAG_TO_REORDER')); ?>"><span class="icon-ellipsis-v"></span></span>
                                            <?php echo $this->escape($infoField->display_name); ?>
                                            <?php if (!empty($infoField->retired)) : ?>
                                                <span class="badge bg-secondary fw-normal ms-1"
                                                      title="<?php echo $this->escape(Text::_('COM_ALFA_COMBI_FIELD_RETIRED_DESC')); ?>"><?php echo Text::_('COM_ALFA_COMBI_FIELD_RETIRED'); ?></span>
                                            <?php endif; ?>
                                        </span>
                                        <?php echo $showonControl($infoField); ?>
                                    </div>
                                    <input type="hidden" name="jform[field_order][]" value="<?php echo (int) $infoField->id; ?>">
                                    <div class="settings-group-rows" data-sortable-info>
                                    <?php foreach ($infoField->selected_value_ids as $valueId) :
                                        $valueId = (int) $valueId;
                                        $poolValue = $infoValueById[$valueId] ?? null;

                                        if ($poolValue === null) {
                                            continue;
                                        }
                                        ?>
                                        <div class="settings-row" data-info-item="<?php echo $valueId; ?>">
                                            <span class="sortable-handler" aria-hidden="true" title="<?php echo $this->escape(Text::_('COM_ALFA_DRAG_TO_REORDER')); ?>"><span class="icon-ellipsis-v"></span></span>
                                            <span class="chip"><?php echo $this->escape($poolValue->display_name); ?></span>
                                            <input type="hidden" name="jform[info_values][]" value="<?php echo $valueId; ?>">
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-info-remove
                                                    aria-label="<?php echo Text::_('JACTION_DELETE'); ?>">
                                                <span class="icon-trash" aria-hidden="true"></span>
                                            </button>
                                        </div>
                                    <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="tools-hint mb-0" data-info-empty <?php echo $hasInfo ? 'hidden' : ''; ?>><?php echo Text::_('COM_ALFA_COMBI_INFO_NONE'); ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($liveChoiceFields) : ?>
                <?php
                // LAZY popup: the body is fetched on first open via
                // item.fieldsPopup (zero page weight until needed), same
                // idea as the Studio iframe. The footer exists up front;
                // Generate stays disabled until content + valid selection.
                echo HTMLHelper::_(
                    'bootstrap.renderModal',
                    'combinationGeneratorModal',
                    [
                        'title' => Text::_('COM_ALFA_COMBI_GENERATE'),
                        'footer' => '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">'
                            . Text::_('JCANCEL') . '</button>'
                            . '<button type="button" class="btn btn-primary" data-generate disabled>'
                            . '<span class="icon-cog" aria-hidden="true"></span> ' . Text::_('COM_ALFA_COMBI_GENERATE_BTN') . '</button>',
                    ],
                    '<div class="text-center p-4" data-popup-lazy><span class="spinner-border" role="status" aria-hidden="true"></span></div>',
                );
                ?>
            <?php endif; ?>

            <?php if ($optionFields) : ?>
                <?php
                echo HTMLHelper::_(
                    'bootstrap.renderModal',
                    'itemOptionsModal',
                    [
                        'title' => Text::_('COM_ALFA_COMBI_SET_OPTIONS'),
                        'footer' => '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">'
                            . Text::_('JCANCEL') . '</button>'
                            . '<button type="button" class="btn btn-primary" data-add-options disabled>'
                            . Text::_('COM_ALFA_COMBI_ADD') . '</button>',
                    ],
                    '<div class="text-center p-4" data-popup-lazy><span class="spinner-border" role="status" aria-hidden="true"></span></div>',
                );
                ?>
            <?php endif; ?>

            <?php if ($infoFields) : ?>
                <?php
                echo HTMLHelper::_(
                    'bootstrap.renderModal',
                    'itemInfoModal',
                    [
                        'title' => Text::_('COM_ALFA_COMBI_SET_INFO'),
                        'footer' => '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">'
                            . Text::_('JCANCEL') . '</button>'
                            . '<button type="button" class="btn btn-primary" data-add-info disabled>'
                            . Text::_('COM_ALFA_COMBI_ADD') . '</button>',
                    ],
                    '<div class="text-center p-4" data-popup-lazy><span class="spinner-border" role="status" aria-hidden="true"></span></div>',
                );
                ?>
            <?php endif; ?>

            <?php if ($combinations) : ?>
                <?php
                // ONE shared Studio dialog for every variant: core bootstrap
                // modal, exactly like the order-edit popups (native
                // modal-header carries the variant title, set on open). A
                // single lazy iframe means zero per-variant page weight. The
                // dialog takes most of the viewport, so the editor's tabs and
                // field grids render as on a full screen, not stacked as on a phone.
                echo HTMLHelper::_(
                    'bootstrap.renderModal',
                    'combinationStudioModal',
                    [
                        'title' => Text::_('COM_ALFA_TITLE_COMBINATION_EDIT'),
                        'modalWidth' => 90,
                        'bodyHeight' => 70,
                    ],
                    '<iframe id="combination-frame" src="about:blank" title="" loading="lazy"'
                    . ' style="width:100%;height:70vh;border:0;display:block"></iframe>',
                );
                ?>
            <?php endif; ?>

            <?php if ($optionFields || $infoFields) : ?>
                <?php
                // ONE shared visibility (ShowOn) dialog for every non-variant field:
                // the body is fetched per field on open (item.fieldsPopup
                // type=visibility), the rule saved on the footer button
                // (item.saveVisibility). Field-agnostic, so one modal serves all.
                echo HTMLHelper::_(
                    'bootstrap.renderModal',
                    'itemVisibilityModal',
                    [
                        'title' => Text::_('COM_ALFA_SHOWON_MODAL_TITLE'),
                        'footer' => '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">'
                            . Text::_('JCANCEL') . '</button>'
                            . '<button type="button" class="btn btn-primary" data-showon-save>'
                            . '<span class="icon-save" aria-hidden="true"></span> ' . Text::_('JSAVE') . '</button>',
                    ],
                    '<div class="text-center p-4" data-showon-body><span class="spinner-border" role="status" aria-hidden="true"></span></div>',
                );
                ?>
            <?php endif; ?>

        </fieldset>
    </div>
</div>
