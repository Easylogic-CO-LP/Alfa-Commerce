<?php

/**
 * A PRODUCT'S SECTIONS TAB, AS THE OWNER RULED ON 9 DEC: JOOMLA'S VERTICAL FORM, AND THE SECTION SCREEN'S VARIABLES
 * UNDER EACH ROW'S EDITOR.
 *
 * The tab drew its rows in the product form's horizontal layout: each label in a column to the left, the editor
 * squeezed beside it. It is drawn now as the General tab draws the description, in Joomla's own vertical form.
 *
 *   [ST1] ★ the Sections tab draws its fieldset inside Joomla's form-vertical, as the General tab draws the description,
 *         and no stylesheet of the component lays a row's fields out again beside their labels.
 *
 * Reads files only: nothing is written.
 *
 *   php tests/item/product-sections-tab-suite.php                (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/product-sections-tab-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminTmpl = $installed ? $component . '/tmpl' : $component . '/administrator/tmpl';
$media = $installed ? $docroot . '/media/com_alfa' : $component . '/media';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

/**
 * A tab of the product form as the template writes it, from its addTab to its endTab, with its markup's elements in
 * order: each opening and closing div with its classes, and each fieldset it renders.
 *
 * @return list<string>
 */
$tab = static function (string $template, string $name): array {
    $start = strpos($template, "'uitab.addTab', 'myTab', '" . $name . "'");

    if ($start === false) {
        return [];
    }

    $end = strpos($template, "'uitab.endTab'", $start);
    $body = substr($template, $start, ($end === false ? \strlen($template) : $end) - $start);
    preg_match_all('/<div class="([^"]*)"|<\/div>|renderFieldset\(\'(\w+)\'\)/', (string) preg_replace('/<\?php\s*\/\/.*?\?>/s', '', $body), $found, PREG_SET_ORDER);

    return array_map(static fn (array $match): string => ($match[2] ?? '') !== '' ? 'fieldset ' . $match[2] : ($match[0] === '</div>' ? '/div' : 'div ' . $match[1]), $found);
};

/** The divs a fieldset is drawn inside, outermost first. */
$around = static function (array $elements, string $fieldset): array {
    $open = [];

    foreach ($elements as $element) {
        if ($element === 'fieldset ' . $fieldset) {
            return $open;
        }

        if ($element === '/div') {
            array_pop($open);
        } elseif (str_starts_with($element, 'div ')) {
            $open[] = substr($element, 4);
        }
    }

    return ['not drawn'];
};

// ST1
echo "ST1 the Sections tab in Joomla's vertical form\n";
$template = (string) file_get_contents($adminTmpl . '/item/edit.php');
$general = $around($tab($template, 'general'), 'general');
$sections = $around($tab($template, 'sections'), 'sections');
$check('[ST1] the General tab draws the description inside form-vertical, the layout the Sections tab follows', \in_array('form-vertical', $general, true), true);
$check('[ST1] ★ the Sections tab draws its fieldset inside Joomla\'s form-vertical', \in_array('form-vertical', $sections, true), true);

// A component stylesheet that sets a row's fields back beside their labels would undo it.
$sideways = [];

foreach (glob($media . '/css/admin/*.css') ?: [] as $file) {
    if (str_contains(basename($file), '.min.')) {
        continue;
    }

    preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file)), $rules, PREG_SET_ORDER);

    foreach ($rules as [, $selector, $body]) {
        if (preg_match('/form-vertical|#fieldset-sections|subform-repeatable-group(?!.*(?:prices|order-items))/', $selector) === 1 && preg_match('/flex-direction\s*:\s*row|float\s*:\s*left/', $body) === 1) {
            $sideways[] = basename($file) . ' ' . trim($selector);
        }
    }
}

$check('[ST1] no stylesheet of the component lays a row\'s fields out beside their labels again', $sideways, []);

echo "\nproduct sections tab: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
