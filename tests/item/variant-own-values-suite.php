<?php

/**
 * WHAT A VARIANT HOLDS OF ITS OWN IS COUNTED ONCE, SHOWN UNDER ITS NAME AND ON ITS EDIT WINDOW'S TABS, AND EACH SUCH
 * FIELD CAN BE GIVEN BACK TO THE PRODUCT.
 *
 * The variants table had a column of its own for what a variant customises, with an "inherits everything" chip and a
 * count of overrides that took a variant's translations as one per language row; the Edit window said nothing of which
 * fields were the variant's own.
 *
 *   [V1] ★ one helper counts it, ItemFieldsAdminHelper::ownValues(): each field with a value of its own is one entry
 *        named with its label (a text one per language), a quantity rule of exactly 0 is not its own, and the price
 *        rows, adjustments and images are counted apart; each tab's count is made from the same entries.
 *   [V2] ★ the table draws it as small tags under the variant's name and values, in one wrapping row, each a button
 *        opening the variant on the tab that holds it, the tag of its own values naming its fields; no column of its
 *        own, no "inherits everything" tag: the variant column's heading says it once.
 *   [V3] ★ the Edit window: each tab's title carries its count (none at 0), and each field with a value of its own a
 *        note (Own value, with its languages for a text) and an As the product button.
 *   [V4] the button empties the field's control (a select and radio buttons to their first choice, As the product; a
 *        box or an editor to nothing), marks the window changed, takes the note away and lowers its tab's count.
 *   [V5] the words: the new keys are in the language file, the column's and the old tag's are gone.
 *
 * Reads files and runs the helper on a variant made here: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/variant-own-values-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';

// The component's classes from its folder, without the application: the helper reads only what it is given.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Alfa\\Component\\Alfa\\Administrator\\';

    if (str_starts_with($class, $prefix)) {
        $file = JPATH_ADMINISTRATOR . '/components/com_alfa/src/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';
        is_file($file) && require_once $file;
    }
});

use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "What a variant holds of its own is counted once and shown where it is changed\n" . str_repeat('=', 70) . "\n";

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$grid = $read($admin . '/tmpl/item/edit_combinations.php');
$window = $read($admin . '/layouts/combinations/detail.php');
$script = $read(JPATH_ROOT . '/media/com_alfa/js/admin/combinations.js');
$styles = $read(JPATH_ROOT . '/media/com_alfa/css/admin/combinations.css');
$words = $read($admin . '/languages/en-GB/com_alfa.ini') ?: $read(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini');

if ($grid === '' || $window === '' || $script === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

echo "V1 one count\n";
$descriptors = [];

foreach (['weight' => 'Weight', 'width' => 'Width', 'height' => 'Height', 'depth' => 'Depth', 'quantity_min' => 'Minimum', 'discount_rules' => 'Discount rules', 'backorder' => 'Backorders'] as $name => $label) {
    $descriptors[$name] = (object) ['multilingual' => false, 'label' => $label];
}

$variant = (object) [
    'weight' => '2', 'width' => '2', 'height' => '2', 'depth' => '2', 'quantity_min' => '0.00000000', 'discount_rules' => 0, 'backorder' => null,
    'price_rows' => [['_mode' => 'price'], ['_mode' => 'price'], ['_mode' => 'adjust']], 'media_count' => 3, 'translations' => [],
];
$own = ItemFieldsAdminHelper::ownValues(combination: $variant, descriptors: $descriptors);
$check('[V1] ★ each field of its own, named, on its tab; a quantity rule of 0 is not its own', array_map(static fn (array $field): string => $field['label'] . '@' . $field['tab'], $own['fields']),
    ['Weight@combo-logistics', 'Width@combo-logistics', 'Height@combo-logistics', 'Depth@combo-logistics', 'Discount rules@combo-pricing']);
$check('[V1] ★ price rows, adjustments and images apart', [$own['prices'], $own['adjusts'], $own['images']], [2, 1, 3]);
$check('[V1] ★ each tab\'s count from the same entries', $own['tabs'], ['combo-logistics' => 4, 'combo-pricing' => 4, 'combo-media' => 3]);
$none = ItemFieldsAdminHelper::ownValues(combination: (object) ['weight' => null, 'width' => null, 'height' => null, 'depth' => null, 'quantity_min' => null, 'discount_rules' => null, 'backorder' => null, 'translations' => []], descriptors: $descriptors);
$check('[V1] a variant that follows the product in everything holds nothing', $none, ['fields' => [], 'prices' => 0, 'adjusts' => 0, 'images' => 0, 'tabs' => []]);
$helper = $read($admin . '/src/Helper/ItemFieldsAdminHelper.php');
$check('[V1] a text is one entry per language it is written in, named with the language', str_contains($helper, "foreach ((array) (\$combination->translations ?? []) as \$key => \$row) {")
    && str_contains($helper, "\$fields[] = ['field' => \$name, 'label' => \$descriptor->label . ' (' . (\$languageTitles[\$key] ?? \$key) . ')', 'tab' => \$tab];"), true);
$check('[V1] ★ the table and the window count with it', str_contains($grid, 'ItemFieldsAdminHelper::ownValues(combination: $combination, descriptors: $descriptors);')
    && str_contains($window, 'ItemFieldsAdminHelper::ownValues(combination: $combination, descriptors: $descriptors);'), true);

echo "\nV2 the table\n";
$check('[V2] ★ no column of its own: the heading and the cell are gone', str_contains($grid, 'COM_ALFA_ITEM_COMBINATIONS_CUSTOMIZED') || str_contains($grid, 'COM_ALFA_COMBINATION_CHIP_INHERITS'), false);
$check('[V2] ★ the tags sit under the variant\'s name, one wrapping row', (bool) preg_match('/\$variantLayout->render\(\[.*?\]\); \?>.*?<span class="variant-chips">/s', $grid)
    && str_contains($styles, ":where(.alfa-app) .combinations .variant-chips {\n  display: flex;\n  flex-wrap: wrap;\n  gap: 0.25rem;"), true);
$check('[V2] ★ each tag opens the variant on its tab', str_contains($grid, '<button type="button" class="chip" data-open-edit data-open-tab="<?php echo $tag[\'tab\']; ?>"'), true);
$check('[V2] ★ the tag of its own values names its fields and opens the first tab holding one', str_contains($grid, "'fields' => implode(', ', array_column(\$own['fields'], 'label'))")
    && str_contains($grid, "foreach (['combo-general', 'combo-logistics', 'combo-pricing'] as \$tab) {"), true);
$check('[V2] the variant column\'s heading says once what the tags are', str_contains($grid, "Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT_DESC')"), true);

echo "\nV3 the Edit window\n";
preg_match_all("/\\\$tabTitle\\('(COM_ALFA_[A-Z_]+)', '(combo-[a-z]+)'\\)/", $window, $titles);
$check('[V3] ★ each tab\'s title carries its count', $titles[2], ['combo-general', 'combo-logistics', 'combo-pricing', 'combo-media']);
$check('[V3] ★ none at 0', str_contains($window, "return \$view->escape(Text::_(\$key)) . (\$count > 0"), true);
$check('[V3] ★ a field of its own has its note and button: a value, a text, the discount rules', str_contains($window, "return '<div data-own-value>' . \$label . ' ' . \$ownNote(\$name, 'combo-logistics', false) . \$control . '</div>';")
    && str_contains($window, "'<div data-own-value>' . \$field . \$ownNote(\$name, \$tab, true) . '</div>'") && str_contains($window, "\$ownNote('discount_rules', 'combo-pricing', false)"), true);
$check('[V3] a text\'s note names its languages', str_contains($window, "Text::sprintf('COM_ALFA_COMBINATION_OWN_VALUE_IN', implode(', ', \$languages))"), true);

echo "\nV4 As the product\n";
preg_match('/const button = event\.target\.closest\(\'\[data-own-clear\]\'\);.*?\n    \}\);/s', $script, $clear);
$clear = $clear[0] ?? '';
$check('[V4] a select and radio buttons go to their first choice', str_contains($clear, 'select.selectedIndex = 0;') && str_contains($clear, 'radio.checked = index === 0;'), true);
$check('[V4] a box or an editor to nothing', str_contains($clear, "editor.setValue('');") && str_contains($clear, "box.value = '';"), true);
$check('[V4] the window is marked changed', str_contains($clear, "dispatchEvent(new Event('change', { bubbles: true }))"), true);
$check('[V4] the note goes and the tab\'s count drops', str_contains($clear, "button.closest('[data-own-note]')?.remove();") && str_contains($clear, 'badge.hidden = left <= 0;'), true);
$check('[V4] the minified script has it', str_contains($read(JPATH_ROOT . '/media/com_alfa/js/admin/combinations.min.js'), '[data-own-clear]'), true);

echo "\nV5 the words\n";

foreach (['COM_ALFA_ITEM_COMBINATIONS_VARIANT_DESC', 'COM_ALFA_COMBINATION_TAB_OWN_DESC', 'COM_ALFA_COMBINATION_OWN_VALUE', 'COM_ALFA_COMBINATION_OWN_VALUE_IN', 'COM_ALFA_COMBINATION_AS_PRODUCT'] as $key) {
    $check("[V5] {$key} is in the language file", (bool) preg_match('/^' . $key . '="[^"]+"$/m', $words), true);
}

$check('[V5] the column\'s and the old tag\'s words are gone', (bool) preg_match('/^(COM_ALFA_ITEM_COMBINATIONS_CUSTOMIZED|COM_ALFA_COMBINATION_CHIP_INHERITS)=/m', $words), false);

echo "\nvariant own values: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
