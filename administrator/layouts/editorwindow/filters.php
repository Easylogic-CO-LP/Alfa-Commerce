<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Filters part of the editor's Alfa Commerce window: the choices a shopper has on a category's page, or on the page
 * of all the products (FilterChoices::of()), for the products of {acategory 31 show=products} and for a link to the
 * page. Each choice is an input marked with what it writes:
 *
 *   data-ew-filter   its word in the variable: manufacturer=3,7, price_min=, price_max=, on_sale=1, new=1,
 *                    featured=1, field5=12,13 (field 5, values 12 and 13);
 *   data-ew-param    its key in the page's address, as the page reads it: filter[manufacturer][], filter[price_min],
 *                    filter[price_max], filter[on_sale], filter[new], filter[featured], filter[fields][5][].
 *
 * The window's script (editor-window.js, readFilters()) reads the ticked boxes and the prices of 0 or more, and writes
 * them into "Will put in the text:". Overridable as html/layouts/com_alfa/editorwindow/filters.php.
 *
 * @var array{choices: array{manufacturers: list<array{id: int, name: string}>, fields: list<array{id: int, name: string, values: list<array{id: int, name: string}>}>, prices: bool}} $displayData
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$choices = $displayData['choices'];
$box = static function (string $id, string $word, string $param, string $value, string $label) use ($esc): string {
    return '<div class="form-check">'
        . '<input class="form-check-input" type="checkbox" id="' . $esc($id) . '" value="' . $esc($value) . '"'
        . ' data-ew-filter="' . $esc($word) . '" data-ew-param="' . $esc($param) . '">'
        . '<label class="form-check-label" for="' . $esc($id) . '">' . $esc($label) . '</label>'
        . '</div>';
};
?>
<div class="row g-3" data-ew-filters>
    <?php if ($choices['manufacturers'] !== []) : ?>
        <fieldset class="col-12 col-md-6">
            <legend class="h6"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_MANUFACTURERS'); ?></legend>
            <?php foreach ($choices['manufacturers'] as $manufacturer) : ?>
                <?php echo $box('ew-filter-manufacturer-' . $manufacturer['id'], 'manufacturer', 'filter[manufacturer][]', (string) $manufacturer['id'], $manufacturer['name']); ?>
            <?php endforeach; ?>
        </fieldset>
    <?php endif; ?>

    <fieldset class="col-12 col-md-6" aria-labelledby="ew-filter-products-label">
        <div class="mb-2">
            <span class="ew-label h6 mb-0" id="ew-filter-products-label"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_PRODUCTS'); ?></span>
            <?php if ($choices['prices']) : ?>
                <?php echo LayoutHelper::render('editorwindow.help', ['more' => Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_PRODUCTS_DESC'), 'about' => Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_PRODUCTS')], null, ['component' => 'com_alfa', 'client' => 1]); ?>
            <?php endif; ?>
        </div>
        <?php if ($choices['prices']) : ?>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label" for="ew-filter-price-min"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_PRICE_FROM'); ?></label>
                    <input type="number" class="form-control form-control-sm" id="ew-filter-price-min" min="0" step="any"
                           data-ew-filter="price_min" data-ew-param="filter[price_min]">
                </div>
                <div class="col-6">
                    <label class="form-label" for="ew-filter-price-max"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_PRICE_TO'); ?></label>
                    <input type="number" class="form-control form-control-sm" id="ew-filter-price-max" min="0" step="any"
                           data-ew-filter="price_max" data-ew-param="filter[price_max]">
                </div>
            </div>
            <?php echo $box('ew-filter-on-sale', 'on_sale', 'filter[on_sale]', '1', Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_ON_SALE')); ?>
        <?php endif; ?>
        <?php echo $box('ew-filter-new', 'new', 'filter[new]', '1', Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_NEW')); ?>
        <?php echo $box('ew-filter-featured', 'featured', 'filter[featured]', '1', Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_FEATURED')); ?>
        <?php if (!$choices['prices']) : ?>
            <div class="form-text"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTER_NO_PRICES'); ?></div>
        <?php endif; ?>
    </fieldset>

    <?php foreach ($choices['fields'] as $field) : ?>
        <fieldset class="col-12 col-md-6">
            <legend class="h6"><?php echo $esc($field['name']); ?></legend>
            <?php foreach ($field['values'] as $value) : ?>
                <?php echo $box('ew-filter-field-' . $field['id'] . '-' . $value['id'], 'field' . $field['id'], 'filter[fields][' . $field['id'] . '][]', (string) $value['id'], $value['name']); ?>
            <?php endforeach; ?>
        </fieldset>
    <?php endforeach; ?>
</div>
