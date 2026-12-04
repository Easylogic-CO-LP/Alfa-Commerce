<?php

/**
 * A VIRTUAL PRODUCT'S VARIANT COUNTS ON ITS STOCK TAB ONLY WHAT ITS EDIT WINDOW SHOWS THERE.
 *
 * A virtual product ships nothing, so its variants' Edit window shows no weight or sizes; yet the window's Stock tab
 * badge, and the variants table's tag, counted a weight or a size the variant still held from before as values of its
 * own, on a tab that shows none of them. The item view now hands the window and the table the overridable fields of
 * its product's kind (getCombinationOverrideDescriptors(virtual:)), which leave the weight and the sizes out of a
 * virtual product's, and both count from those; the window keeps no rule of its own.
 *
 *   [V1] ★ a virtual product's variant holding its own weight, width, height, depth and low stock message: counted from
 *         the virtual product's fields, its Stock tab badge is 1 (the message), not 5; from a physical product's, 5.
 *   [V2] ★ the item view hands over the fields of its product's kind, by the product's virtual switch.
 *   [V3] those fields leave out exactly the weight and the sizes on a virtual product.
 *   [V4] ★ the Edit window keeps no virtual rule of its own and counts its badges from the fields it is given, as the
 *         variants table counts its tags.
 *
 * Reads the component's files and runs V1 on the helper's own count: nothing is written.
 *
 *   php tests/item/variant-virtual-badge-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/variant-virtual-badge-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

// The component's own files: beside this suite in the repository, in the component's folders on a site.
$locate = static function (string $inRepository, string $onSite) use ($docroot): string {
    $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

    return is_file($file) ? $file : '';
};
$files = [
    'helper' => $locate('administrator/src/Helper/ItemFieldsAdminHelper.php', 'administrator/components/com_alfa/src/Helper/ItemFieldsAdminHelper.php'),
    'view' => $locate('administrator/src/View/Item/HtmlView.php', 'administrator/components/com_alfa/src/View/Item/HtmlView.php'),
    'window' => $locate('administrator/layouts/combinations/detail.php', 'administrator/components/com_alfa/layouts/combinations/detail.php'),
    'table' => $locate('administrator/tmpl/item/edit_combinations.php', 'administrator/components/com_alfa/tmpl/item/edit_combinations.php'),
];

if (\in_array('', $files, true)) {
    fwrite(STDERR, 'Not found: ' . implode(', ', array_keys($files, '', true)) . "\n");
    exit(2);
}

$read = static fn (string $key): string => (string) file_get_contents($files[$key]);

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "A virtual product's variant counts on its Stock tab only what its Edit window shows\n" . str_repeat('=', 70) . "\n";

require_once $files['helper'];

$helper = 'Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper';
$dimensions = (array) constant($helper . '::COMBINATION_DIMENSION_FIELDS');

// ── V1 ──────────────────────────────────────────────────────────────────────
echo "V1 the count\n";
// The overridable fields as the window gets them: a physical product's hold the weight and the sizes, a virtual
// product's the same less them (V3 reads the function that leaves them out).
$field = static fn (string $label): object => (object) ['label' => $label, 'multilingual' => false];
$physical = [
    'weight' => $field('Weight'), 'width' => $field('Width'), 'height' => $field('Height'), 'depth' => $field('Depth'),
    'stock_low_message' => $field('Low stock message'),
];
$virtual = array_diff_key($physical, array_flip($dimensions));
$variant = (object) ['weight' => '2.00000000', 'width' => '3.00000000', 'height' => '4.00000000', 'depth' => '5.00000000', 'stock_low_message' => 'Few left'];
$stockBadge = static fn (array $descriptors): int => (int) ($helper::ownValues(combination: $variant, descriptors: $descriptors)['tabs']['combo-logistics'] ?? 0);
$check('[V1] ★ a virtual product\'s variant: its Stock tab badge counts the message alone', $stockBadge($virtual), 1);
$check('[V1] a physical product\'s variant: the weight, the sizes and the message', $stockBadge($physical), 5);

// ── V2 ──────────────────────────────────────────────────────────────────────
echo "V2 the item view\n";
$check('[V2] ★ the item view hands over the fields of its product\'s kind, by the product\'s virtual switch', (bool) preg_match(
    '~\$this->combinationOverrideFields = \\\\Alfa\\\\Component\\\\Alfa\\\\Administrator\\\\Helper\\\\ItemFieldsAdminHelper::getCombinationOverrideDescriptors\(\s*virtual: !empty\(\$this->item->is_virtual\),\s*\);~',
    $read('view'),
), true);

// ── V3 ──────────────────────────────────────────────────────────────────────
echo "V3 the fields of a virtual product\n";
$check('[V3] they leave out exactly the weight and the sizes', [
    $dimensions,
    str_contains($read('helper'), 'if ($virtual && \in_array($name, self::COMBINATION_DIMENSION_FIELDS, true)) {'),
], [['weight', 'width', 'height', 'depth'], true]);

// ── V4 ──────────────────────────────────────────────────────────────────────
echo "V4 the window and the table\n";
$window = $read('window');
$check('[V4] ★ the Edit window keeps no virtual rule of its own and counts its badges from the fields it is given', [
    str_contains($window, '$itemIsVirtual'),
    (bool) preg_match('~COMBINATION_DIMENSION_FIELDS, true\)\) \{\s*\$dimensionOverrides\[\] = \$descriptor;~', $window),
    str_contains($window, '$descriptors = (array) $displayData[\'descriptors\'];'),
    str_contains($window, 'ItemFieldsAdminHelper::ownValues(combination: $combination, descriptors: $descriptors);'),
], [false, true, true, true]);
$check('[V4] the variants table counts its tags from the same fields', [
    str_contains($read('table'), '$descriptors = is_array($this->combinationOverrideFields ?? null) ? $this->combinationOverrideFields : [];'),
    str_contains($read('table'), '$own = ItemFieldsAdminHelper::ownValues(combination: $combination, descriptors: $descriptors);'),
], [true, true]);

echo "\nvariant virtual badge: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
