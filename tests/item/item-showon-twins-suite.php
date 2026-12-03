<?php

/**
 * A PRODUCT'S FIELD THAT ITS VISIBILITY RULE HIDES IS HIDDEN ALIKE IN THE BROWSER AND ON THE SERVER: WHAT THE BROWSER
 * SENDS IS WHAT THE CART KEEPS, AND THE ADD TO CART BUTTON ASKS FOR WHAT THE SERVER REQUIRES.
 *
 * A product's fields carry visibility rules (ShowOn): Gift wrap shows only for Size S, Ribbon only while Gift wrap is
 * Yes, and so on. The browser applies them (the ShowOn engine hides a field and disables its inputs, so it sends
 * nothing for it); the server applies the same rules when the product goes into a cart or onto an order
 * (ItemConfigurationHelper::hiddenFields(), settled by SubmitAuthority with the same RuleEvaluator), and drops what a
 * request sends for a hidden field. This suite draws the product's buy form from the Choice field's own layouts with
 * the attributes the product page gives each field (Surfaces::showonAttr(), InitialState::hiddenAttr()), runs the
 * product page's own scripts on it in node (rule-evaluator.js, state-reader.js, showon-engine.js, variant.js, through
 * tests/item/item-showon-browser.js) and compares, on every point of a grid of choices:
 *
 *   [ST1] ★ the fields the browser switches off are the fields the server hides, on a page drawn with the choices
 *         (as after a change of variant, the engine starting from the server's first paint) and on a page where the
 *         customer makes them one by one;
 *   [ST2] ★ what the browser sends (the enabled controls) is what the server keeps of a request that sends a value
 *         for every field, hidden ones included: a hidden field's value is dropped, a shown one's kept;
 *   [ST3] ★ the add to cart button: a required field the rules hide is not asked for, a required field that shows
 *         and has no value is (the button is disabled and its hint names it), as the server requires;
 *   [ST4] ★ a rule that names another fact of a field than its value (12.ready) is judged by its other conditions on
 *         both sides, and no field of a product publishes or produces such a fact: no class implements
 *         ProvidesState, and no layout of a product's field writes data-state-;
 *   [ST5] the rules survive the field loader's guard as drawn (ItemFieldsHelper::resolveEffectiveShowon()), and the
 *         Choice field's list offers Choose with an empty value.
 *
 * The product, its fields and its choices are made in memory: nothing is read from or written to a database, no cart
 * is opened and no stock is touched. Joomla is not booted: its vendor folder is read for its framework classes, Text
 * answers the key. Needs node.
 *
 *   php tests/item/item-showon-twins-suite.php joomla=<docroot>     (from the repository)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace {
    PHP_SAPI === 'cli' or exit;

    define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    $node = trim((string) shell_exec('command -v node 2>/dev/null'));

    if ($node === '') {
        fwrite(STDERR, "node is needed: the browser's half runs the product page's own scripts.\n");
        exit(2);
    }

    require_once $docroot . '/libraries/vendor/autoload.php';

    $repository = \dirname(__DIR__, 2);

    foreach ([
        'site/src/Service/FieldState/StateBag.php',
        'site/src/Service/FieldState/ProvidesState.php',
        'site/src/Service/FieldState/EnumerableFieldState.php',
        'site/src/Service/FieldState/StateBagBuilder.php',
        'site/src/Service/ShowOn/RuleEvaluator.php',
        'site/src/Service/ShowOn/SubmitAuthority.php',
        'site/src/Service/ShowOn/InitialState.php',
        'site/src/Service/Variant/CombinationResolver.php',
        'site/src/Helper/ItemFieldsHelper.php',
        'administrator/src/Event/ItemFields/Surfaces.php',
        'administrator/src/Helper/ItemConfigurationHelper.php',
    ] as $file) {
        if (!is_file($repository . '/' . $file)) {
            fwrite(STDERR, "The component's {$file} was not found: the suite runs from the repository.\n");
            exit(2);
        }

        require_once $repository . '/' . $file;
    }

    use Alfa\Component\Alfa\Administrator\Event\ItemFields\Surfaces;
    use Alfa\Component\Alfa\Administrator\Helper\ItemConfigurationHelper;
    use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
    use Alfa\Component\Alfa\Site\Service\FieldState\StateBagBuilder;
    use Alfa\Component\Alfa\Site\Service\ShowOn\InitialState;
    use Joomla\Registry\Registry;

    $pass = 0;
    $fail = 0;

    function is_same(string $what, mixed $got, mixed $want): void
    {
        global $pass, $fail;

        if ($got === $want) {
            $pass++;

            return;
        }

        $fail++;
        echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
    }

    /** One condition of a rule. */
    function leaf(string $operand, mixed $value, string $operator = '='): array
    {
        return ['operand' => $operand, 'operator' => $operator, 'value' => $value];
    }

    /** A rule: its conditions, all or any of them, showing or hiding the field. */
    function rule(array $rules, string $match = 'all', string $action = 'show'): array
    {
        return ['match' => $match, 'action' => $action, 'rules' => $rules];
    }

    // THE PRODUCT. Size is its variant (S, M); the rest are options, in the order the product page draws them. Each rule
    // reads only earlier fields, as the loader's guard requires.
    //   11 Gift wrap   radios, required, shows for Size S
    //   12 Ribbon      a list, required, shows while Gift wrap is Yes
    //   13 Card        radios, made inert (Disable) unless Ribbon is Gold
    //   14 Tag         radios, hidden while Ribbon is empty
    //   15 Note        radios, shows while Gift wrap is No, or while Ribbon is not Red and Card is Small
    //   16 Seal        radios, shows while Ribbon is ready (a fact no field publishes) and Gift wrap is Yes
    //   17 Packaging   radios, required, no rule
    $definitions = [
        10 => ['name' => 'Size', 'mode' => 'radio', 'values' => [1001 => 'S', 1002 => 'M'], 'variant' => true],
        11 => ['name' => 'Gift wrap', 'mode' => 'radio', 'values' => [1101 => 'Yes', 1102 => 'No'], 'required' => true, 'rule' => rule([leaf('10.value', 1001)])],
        12 => ['name' => 'Ribbon', 'mode' => 'select', 'values' => [1201 => 'Red', 1202 => 'Gold'], 'required' => true, 'rule' => rule([leaf('11.value', 1101)])],
        13 => ['name' => 'Card', 'mode' => 'radio', 'values' => [1301 => 'Small', 1302 => 'Large'], 'rule' => rule([leaf('12.value', [1202], 'in')]), 'effect' => 'disable'],
        14 => ['name' => 'Tag', 'mode' => 'radio', 'values' => [1401 => 'Plain'], 'rule' => rule([leaf('12.value', null, 'empty')], 'all', 'hide')],
        15 => ['name' => 'Note', 'mode' => 'radio', 'values' => [1501 => 'Printed', 1502 => 'Handwritten'], 'rule' => rule([leaf('11.value', 1102), rule([leaf('12.value', 1201, '!='), leaf('13.value', 1301)])], 'any')],
        16 => ['name' => 'Seal', 'mode' => 'radio', 'values' => [1601 => 'Wax'], 'rule' => rule([leaf('12.ready', 1), leaf('11.value', 1101)])],
        17 => ['name' => 'Packaging', 'mode' => 'radio', 'values' => [1701 => 'Box', 1702 => 'Bag'], 'required' => true],
    ];
    $required = [11, 12, 17];
    $rank = 0;
    $fieldMeta = [];

    foreach (array_keys($definitions) as $fieldId) {
        $fieldMeta[$fieldId] = ['role' => empty($definitions[$fieldId]['variant']) ? 1 : 0, 'rank' => $rank++];
    }

    $fields = [];
    $guard = new \ReflectionMethod(ItemFieldsHelper::class, 'resolveEffectiveShowon');

    foreach ($definitions as $fieldId => $definition) {
        $field = (object) [
            'id' => $fieldId,
            'type' => 'choice',
            'display_name' => $definition['name'],
            'required' => !empty($definition['required']) ? 1 : 0,
            'informational' => 0,
            'values' => array_map(static fn (int $id, string $name): object => (object) ['id' => $id, 'display_name' => $name], array_keys($definition['values']), $definition['values']),
            'params_decoded' => isset($definition['rule'])
                ? ['showon' => json_encode($definition['rule']), 'showon_effect' => $definition['effect'] ?? 'hide']
                : [],
            'config' => new Registry([]),
        ];

        // The field loader's guard, as the product page and the cart load the product.
        $guard->invoke(null, $field, [1001 => true, 1002 => true], $fieldMeta);
        $fields[$fieldId] = $field;
    }

    is_same(
        '[ST5] the rules survive the field loader\'s guard as drawn',
        array_keys(array_filter($fields, static fn (object $field): bool => isset($field->params_decoded['showon']))),
        [11, 12, 13, 14, 15, 16],
    );

    $item = (object) [
        'id' => 1,
        'fields' => array_values($fields),
        'combinations' => [(object) ['id' => 51, 'value_ids' => [1001]], (object) ['id' => 52, 'value_ids' => [1002]]],
    ];

    // THE PAGE. The buy form as the product page draws it for these choices: each field's surface wrapped as
    // site/layouts/item/surfaces.php wraps it, the Choice field's own layout inside, the add to cart button and its
    // hint as site/layouts/cart/add.php draws them. The form carries no reload address (data-action): a change asks the
    // server for no new page here, the drawn cases are that page.
    $layouts = $repository . '/plugins/alfa-item-fields/choice/tmpl/';

    $page = static function (array $choices) use ($item, $fields, $definitions, $required, $layouts): string {
        $item->variant = (object) ['variantFieldIds' => [10], 'selection' => isset($choices[10]) ? [10 => $choices[10]] : []];
        $item->selectedOptionValueIds = array_values(array_diff_key($choices, [10 => true]));
        $bag = StateBagBuilder::fromItem($item);
        $html = '<div class="item-container" data-item-id="1"><form class="item-buy-form" data-item-form action="add" method="post">'
            . '<input type="hidden" name="item_id" value="1"><div class="item-fields-surfaces">';

        foreach ($fields as $fieldId => $field) {
            $definition = $definitions[$fieldId];
            $ids = array_keys($definition['values']);
            $displayData = [
                'field' => $field,
                'values' => $field->values,
                'inputName' => (!empty($definition['variant']) ? 'sel' : 'opt') . '[' . $fieldId . ']',
                'reloadScope' => !empty($definition['variant']) ? 'item' : 'price',
                'selected' => (int) ($choices[$fieldId] ?? 0),
                'available' => array_fill_keys($ids, true),
                'inStock' => array_fill_keys($ids, true),
                'unavailableMode' => 'disabled',
            ];

            ob_start();
            (static function (array $displayData, string $file): void {
                require $file;
            })($displayData, $layouts . 'item-' . $definition['mode'] . '.php');
            $inner = (string) ob_get_clean();

            $html .= '<div class="item-field-surface" data-surface="buy-form"' . Surfaces::showonAttr($field) . InitialState::hiddenAttr($field, $bag) . '>'
                . $inner . '</div>';
        }

        $labels = [];

        foreach ($required as $fieldId) {
            $labels[$fieldId] = $definitions[$fieldId]['name'];
        }

        $html .= '</div><div class="item-cart-add"><p class="item-cart-required-hint" data-required-hint-box hidden></p>'
            . '<button class="item-cart-btn" data-action="cart-add" data-required-hint-prefix="Choose first: "'
            . ' data-required-labels="' . htmlspecialchars((string) json_encode($labels), ENT_QUOTES, 'UTF-8') . '"'
            . ' data-required-fields="' . implode(',', $required) . '" data-required-payload="" data-required-hint="Choose first">Add to cart</button>'
            . '</div></form></div>';

        return $html;
    };

    /** The page's markup as a tree the browser's half builds its document from. */
    $tree = static function (string $html): array {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        libxml_clear_errors();

        $walk = static function (\DOMElement $element) use (&$walk): array {
            $node = ['tag' => strtolower($element->tagName), 'attrs' => [], 'children' => [], 'text' => ''];

            foreach ($element->attributes as $attribute) {
                $node['attrs'][] = [$attribute->name, $attribute->value];
            }

            foreach ($element->childNodes as $child) {
                if ($child instanceof \DOMElement) {
                    $node['children'][] = $walk($child);
                } elseif ($child instanceof \DOMText) {
                    $node['text'] .= $child->wholeText;
                }
            }

            return $node;
        };

        $body = $document->getElementsByTagName('body')->item(0);

        foreach ($body->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                return $walk($child);
            }
        }

        throw new \RuntimeException('the page drew nothing');
    };

    // THE GRID. Every answer of the fields the rules read (none, or each value), and a value for every other field,
    // so each case sends something for every field the rules could hide. Packaging is answered or not.
    $grid = [];

    foreach ([null, 1001, 1002] as $size) {
        foreach ([null, 1101, 1102] as $wrap) {
            foreach ([null, 1201, 1202] as $ribbon) {
                foreach ([null, 1301, 1302] as $card) {
                    foreach ([null, 1701] as $packaging) {
                        $grid[] = array_filter([10 => $size, 11 => $wrap, 12 => $ribbon, 13 => $card, 14 => 1401, 15 => 1501, 16 => 1601, 17 => $packaging]);
                    }
                }
            }
        }
    }

    $cases = [];

    foreach ($grid as $index => $choices) {
        // Drawn: the page as the server draws it with these choices, the engine starting from its first paint.
        $cases[] = ['id' => 'drawn-' . $index, 'tree' => $tree($page($choices)), 'choose' => []];

        // Live: a page with no choice, the customer making them in the page's order.
        $live = [];

        foreach ($choices as $fieldId => $valueId) {
            $live[] = [($fieldId === 10 ? 'sel' : 'opt') . '[' . $fieldId . ']', (string) $valueId];
        }

        $cases[] = ['id' => 'live-' . $index, 'tree' => $tree($page([])), 'choose' => $live];
    }

    $scripts = [
        $repository . '/media/js/site/item/variant.js',
        $repository . '/media/js/site/showon/rule-evaluator.js',
        $repository . '/media/js/site/showon/state-reader.js',
        $repository . '/media/js/site/showon/showon-engine.js',
    ];
    $process = proc_open(
        [$node, __DIR__ . '/item-showon-browser.js'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );

    if (!\is_resource($process)) {
        fwrite(STDERR, "node could not be started.\n");
        exit(2);
    }

    fwrite($pipes[0], (string) json_encode(['scripts' => $scripts, 'cases' => $cases]));
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $browser = json_decode($out, true);

    if ($exit !== 0 || !\is_array($browser) || \count($browser) !== \count($cases)) {
        fwrite(STDERR, "The browser's half failed (exit {$exit}):\n{$err}\n");
        exit(1);
    }

    // THE SERVER. A request that sends a value for every field of the case, hidden ones included.
    $request = static fn (array $choices): array => [
        'selection' => isset($choices[10]) ? [10 => $choices[10]] : [],
        'optionValueIds' => array_diff_key($choices, [10 => true]),
        'payloads' => [],
    ];

    /** A request's answers as field => value, only the ones that carry a value. */
    $answers = static function (array $request): array {
        $out = [];

        foreach ($request['selection'] + $request['optionValueIds'] as $fieldId => $valueId) {
            if ((int) $valueId > 0) {
                $out[(int) $fieldId] = (int) $valueId;
            }
        }

        ksort($out);

        return $out;
    };

    /** What the browser sent, read as the server reads sel[] and opt[]. */
    $sent = static function (array $pairs): array {
        $out = [];

        foreach ($pairs as [$name, $value]) {
            if (preg_match('/^(sel|opt)\[(\d+)\]$/', (string) $name, $m) && (int) $value > 0) {
                $out[(int) $m[2]] = (int) $value;
            }
        }

        ksort($out);

        return $out;
    };

    $tally = ['off' => [0, 0], 'sent' => [0, 0], 'button' => [0, 0], 'hidden' => [], 'dropped' => 0, 'kept' => 0, 'asked' => 0, 'excused' => 0];
    $mismatches = [];

    foreach ($browser as $result) {
        [$mode, $index] = explode('-', (string) $result['id'], 2);
        $choices = $grid[(int) $index];
        $hidden = ItemConfigurationHelper::hiddenFields(item: $item, request: $request($choices));
        $kept = $answers(ItemConfigurationHelper::withoutFields(request: $request($choices), fieldIds: $hidden));
        $hiddenIds = array_keys($hidden);
        sort($hiddenIds);
        $missing = [];

        foreach ($required as $fieldId) {
            if (isset($hidden[$fieldId])) {
                $tally['excused'] += isset($choices[$fieldId]) ? 0 : 1;

                continue;
            }

            if (!isset($choices[$fieldId])) {
                $missing[] = $definitions[$fieldId]['name'];
            }
        }

        sort($missing);
        $tally['asked'] += \count($missing);
        $tally['dropped'] += \count($answers($request($choices))) - \count($kept);
        $tally['kept'] += \count($kept);
        $tally['hidden'][implode(',', $hiddenIds)] = true;

        $checks = [
            'off' => [$result['off'], $hiddenIds],
            'sent' => [$sent($result['posted']), $kept],
            'button' => [[$result['disabled'], $result['missing']], [$missing !== [], $missing]],
        ];

        foreach ($checks as $kind => [$got, $want]) {
            $tally[$kind][$got === $want ? 0 : 1]++;

            if ($got !== $want && \count($mismatches) < 8) {
                $mismatches[] = "{$kind} {$mode} " . json_encode($choices) . ': browser ' . json_encode($got) . ', server ' . json_encode($want);
            }
        }
    }

    foreach ($mismatches as $line) {
        echo "        {$line}\n";
    }

    $points = \count($grid);
    is_same("[ST1] ★ the fields the browser switches off are the ones the server hides, drawn and live, on {$points} choices", $tally['off'][1], 0);
    is_same('[ST2] ★ what the browser sends is what the server keeps of a request sending every field', $tally['sent'][1], 0);
    is_same('[ST3] ★ the add button asks for the required fields that show and lack a value, and for no hidden one', $tally['button'][1], 0);
    is_same(
        '[ST1] the grid reaches the cases it is for: values dropped and kept, required fields asked for and excused, a chain of three hidden at once',
        [$tally['dropped'] > 0, $tally['kept'] > 0, $tally['asked'] > 0, $tally['excused'] > 0, isset($tally['hidden']['12,13,14,16'])],
        [true, true, true, true, true],
    );

    // [ST4] A fact other than a field's value: skipped on both sides. Seal (16) reads Ribbon's "ready", which neither
    // side has, beside Gift wrap: it shows exactly while Gift wrap is Yes.
    $sealAlone = (object) ['id' => 1, 'combinations' => [], 'fields' => [
        (object) ['id' => 12, 'values' => [(object) ['id' => 1201]], 'params_decoded' => []],
        (object) ['id' => 16, 'values' => [(object) ['id' => 1601]], 'params_decoded' => ['showon' => json_encode(rule([leaf('12.ready', 1)]))]],
    ]];
    is_same(
        '[ST4] ★ a rule on a fact no field publishes is judged by its other conditions; alone, it hides nothing',
        [
            isset(ItemConfigurationHelper::hiddenFields(item: $item, request: $request([10 => 1001, 11 => 1101, 12 => 1201, 16 => 1601]))[16]),
            isset(ItemConfigurationHelper::hiddenFields(item: $item, request: $request([10 => 1001, 11 => 1102, 16 => 1601]))[16]),
            ItemConfigurationHelper::hiddenFields(item: $sealAlone, request: $request([12 => 1201, 16 => 1601])),
            ItemConfigurationHelper::hiddenFields(item: $sealAlone, request: $request([16 => 1601])),
        ],
        [false, true, [], []],
    );

    // The code of the component and its extensions, comments left out: a PHP file's code tokens, a script's text but
    // its comments. The reader of the facts (state-reader.js) is the one script that names data-state-.
    $producers = [];
    $publishers = [];
    $sources = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($repository, \FilesystemIterator::SKIP_DOTS));

    foreach ($sources as $file) {
        $path = substr((string) $file, \strlen($repository) + 1);

        if (!preg_match('#^(administrator|site|api|plugins|modules|media)/.*\.(php|js)$#', $path) || str_ends_with($path, '.min.js')) {
            continue;
        }

        $text = (string) file_get_contents((string) $file);

        if (str_ends_with($path, '.php')) {
            $code = '';

            foreach (token_get_all($text) as $token) {
                if (!\is_array($token) || !\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $code .= \is_array($token) ? $token[1] : $token;
                }
            }
        } else {
            $code = (string) preg_replace('#/\*.*?\*/|(?<![:"\'])//[^\n]*#s', '', $text);
        }

        if (preg_match('/\bclass\s+\w+[^{;]*\bimplements\b[^{;]*\bProvidesState\b/', $code)) {
            $producers[] = $path;
        }

        if ($path !== 'media/js/site/showon/state-reader.js' && preg_match('/data-state-|dataset\.state[A-Z]/', $code)) {
            $publishers[] = $path;
        }
    }

    is_same('[ST4] ★ no class implements ProvidesState: the server produces no fact but a field\'s value', $producers, []);
    is_same('[ST4] ★ no code of the component writes data-state- on a field: the browser reads no fact but a field\'s value', $publishers, []);

    is_same(
        '[ST5] the Choice field\'s list offers Choose with an empty value',
        (bool) preg_match('#<option value="">\s*<\?php echo \$esc\(Text::_\(\'PLG_ALFA_ITEM_FIELDS_CHOICE_CHOOSE\'\)\)#', (string) file_get_contents($layouts . 'item-select.php')),
        true,
    );

    echo "\nitem-showon-twins: {$pass} passed, {$fail} failed ({$points} choices, drawn and live)\n";
    exit($fail === 0 ? 0 : 1);
}

namespace Joomla\CMS\Language {
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }

        public static function sprintf(string $key, mixed ...$values): string
        {
            return $key . ' ' . implode(' ', array_map('strval', $values));
        }
    }
}
