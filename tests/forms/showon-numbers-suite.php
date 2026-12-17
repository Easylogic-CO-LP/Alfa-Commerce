<?php

/**
 * A VISIBILITY RULE NAMES A FIELD BY ITS NUMBER: THE FIELD'S KEY CAN CHANGE AND THE RULE KEEPS WORKING.
 *
 * A rule of a checkout field or of a product's field reads another field at an address of the field's number (7.value),
 * never of its key: the browser reads the field's inputs under data-showon-name="7", the server fills its state under
 * 7, the editor offers 7.value, the summaries label it with the field's name. The update rewrites the rules that named a
 * field by key (colour.value) to its number once. RuleEvaluator, StateBag, SubmitAuthority, ItemFieldsHelper,
 * ShowonSummary, ShowonOperators, Surfaces and the installer script are the component's own; Joomla is not booted and
 * nothing is read from a database: Text answers the key, the installer's parent class is a stand-in, and the plugin
 * list is tests/item/plugin-list-without-joomla.php.
 *
 *   [SN1] ★ the update: colour.value becomes 7.value in every group at any depth, another facet of the field too
 *         (colour.ready becomes 7.ready); a key made only of digits is a key (2026.value becomes 2.value), never read
 *         as a number; an operand whose field part is no key (12.value with no field keyed 12, a field deleted since)
 *         and one of the checkout's own surfaces (invoice_differs) stay; a second run changes nothing.
 *   [SN2] ★ the checkout: a rule on field 4 hides field 5 while 4 is Private and shows it while 4 is Business; the
 *         field's key changes (customer_type to kind) and the rule answers the same, with the posted values under the
 *         new key; a hidden field is named by its key, as the form and the posted values name it; the checkout's
 *         invoice_differs is read by its name.
 *   [SN3] ★ the product's fields: the state is filled under each field's number; a listing card drops a field whose
 *         rule reads a field the product carries but the card does not draw, and keeps it when the card draws that
 *         field; the fields carry no key at all. A rule that names a field the product lacks is dropped and the field
 *         shows, as 2.2.1 did: a key the update could not give a number (a field deleted since) is such a field, never
 *         field 0.
 *   [SN4] the words: a rule's summary names the field it reads by its name, in a product's popup and on the fields'
 *         lists; a field neither carries is named by its number (#7).
 *   [SN5] the markup: a product's field, a checkout field and a filter of the filters module put the field's number in
 *         data-showon-name.
 *
 *   php tests/forms/showon-numbers-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/forms/showon-numbers-suite.php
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

    require_once $docroot . '/libraries/vendor/autoload.php';

    // The plugin list: a product's field is drawn, and in the ShowOn state, only while its plugin boots
    // (ItemConfigurationHelper::isDrawn()), and with no Joomla booted the list is the tests' own.
    require_once \dirname(__DIR__) . '/item/plugin-list-without-joomla.php';

    // The component's own files: beside this suite in the repository, in the component's folders on a site.
    $sources = [
        'StateBag' => ['site/src/Service/FieldState/StateBag.php', 'components/com_alfa/src/Service/FieldState/StateBag.php'],
        'ProvidesState' => ['site/src/Service/FieldState/ProvidesState.php', 'components/com_alfa/src/Service/FieldState/ProvidesState.php'],
        'EnumerableFieldState' => ['site/src/Service/FieldState/EnumerableFieldState.php', 'components/com_alfa/src/Service/FieldState/EnumerableFieldState.php'],
        'StateBagBuilder' => ['site/src/Service/FieldState/StateBagBuilder.php', 'components/com_alfa/src/Service/FieldState/StateBagBuilder.php'],
        'RuleEvaluator' => ['site/src/Service/ShowOn/RuleEvaluator.php', 'components/com_alfa/src/Service/ShowOn/RuleEvaluator.php'],
        'SubmitAuthority' => ['site/src/Service/ShowOn/SubmitAuthority.php', 'components/com_alfa/src/Service/ShowOn/SubmitAuthority.php'],
        'ItemFieldsHelper' => ['site/src/Helper/ItemFieldsHelper.php', 'components/com_alfa/src/Helper/ItemFieldsHelper.php'],
        'ShowonOperators' => ['administrator/src/Helper/ShowonOperators.php', 'administrator/components/com_alfa/src/Helper/ShowonOperators.php'],
        'ShowonSummary' => ['administrator/src/Helper/ShowonSummary.php', 'administrator/components/com_alfa/src/Helper/ShowonSummary.php'],
        'Surfaces' => ['administrator/src/Event/ItemFields/Surfaces.php', 'administrator/components/com_alfa/src/Event/ItemFields/Surfaces.php'],
        'ItemConfigurationHelper' => ['administrator/src/Helper/ItemConfigurationHelper.php', 'administrator/components/com_alfa/src/Helper/ItemConfigurationHelper.php'],
        'PluginId' => ['administrator/src/Plugin/PluginId.php', 'administrator/components/com_alfa/src/Plugin/PluginId.php'],
        'PluginUnavailable' => ['administrator/src/Plugin/PluginUnavailable.php', 'administrator/components/com_alfa/src/Plugin/PluginUnavailable.php'],
        'LoadedPlugin' => ['administrator/src/Plugin/LoadedPlugin.php', 'administrator/components/com_alfa/src/Plugin/LoadedPlugin.php'],
        'script' => ['script.php', 'administrator/components/com_alfa/script.php'],
        'FormFieldsPlugin' => ['administrator/src/Plugin/FormFieldsPlugin.php', 'administrator/components/com_alfa/src/Plugin/FormFieldsPlugin.php'],
        'filters' => ['modules/mod_alfa_filters/tmpl/default_filters.php', 'modules/mod_alfa_filters/tmpl/default_filters.php'],
    ];

    // The plugin's base class and the module's layout are read as text (they are not run here): every other file is loaded.
    $texts = [];

    foreach ($sources as $name => [$inRepository, $onSite]) {
        $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

        if (!is_file($file)) {
            fwrite(STDERR, "The component's {$name} was not found: the suite reads the repository or an installed site.\n");
            exit(2);
        }

        if (\in_array($name, ['FormFieldsPlugin', 'filters'], true)) {
            $texts[$name] = (string) file_get_contents($file);

            continue;
        }

        require_once $file;
    }

    use Alfa\Component\Alfa\Administrator\Event\ItemFields\Surfaces;
    use Alfa\Component\Alfa\Administrator\Helper\ShowonSummary;
    use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
    use Alfa\Component\Alfa\Site\Service\FieldState\StateBagBuilder;
    use Alfa\Component\Alfa\Site\Service\ShowOn\SubmitAuthority;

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

    /** A field definition as the checkout reads it: its number, its key and its params with the rule as JSON. */
    function checkout_field(int $id, string $key, ?array $rule = null): object
    {
        return (object) [
            'id' => $id,
            'field_name' => $key,
            'params' => json_encode($rule === null ? [] : ['showon' => json_encode($rule)]),
        ];
    }

    // [SN1] The update's rewrite.
    $byNumber = static fn (array $rule): array => (new \ReflectionMethod('com_alfaInstallerScript', 'operandsByNumber'))
        ->invoke(null, $rule, ['colour' => 7, 'size' => 9, 'customer_type' => 4, '2026' => 2]);
    $stored = [
        'match' => 'all',
        'action' => 'show',
        'rules' => [
            leaf('colour.value', [31, 32], 'in'),
            ['match' => 'any', 'rules' => [leaf('size.value', 40), ['match' => 'all', 'rules' => [leaf('colour.ready', true)]]]],
            leaf('12.value', 5),
            leaf('gone.value', 1),
            leaf('invoice_differs.value', '1'),
            leaf('2026.value', 3),
        ],
    ];
    $rewritten = $byNumber($stored);

    is_same(
        '[SN1] ★ keys become numbers in every group at any depth, another facet too',
        [$rewritten['rules'][0]['operand'], $rewritten['rules'][1]['rules'][0]['operand'], $rewritten['rules'][1]['rules'][1]['rules'][0]['operand']],
        ['7.value', '9.value', '7.ready'],
    );
    is_same('[SN1] ★ a key made only of digits is a key: 2026.value names the field keyed 2026, number 2', $rewritten['rules'][5]['operand'], '2.value');
    is_same(
        '[SN1] ★ an operand whose field part is no key (12, gone) and the checkout\'s invoice_differs stay',
        [$rewritten['rules'][2]['operand'], $rewritten['rules'][3]['operand'], $rewritten['rules'][4]['operand']],
        ['12.value', 'gone.value', 'invoice_differs.value'],
    );
    is_same('[SN1] the rest of the rule is as stored', [$rewritten['match'], $rewritten['action'], $rewritten['rules'][0]['value'], $rewritten['rules'][1]['match']], ['all', 'show', [31, 32], 'any']);
    is_same('[SN1] ★ a second run changes nothing', $byNumber($rewritten), $rewritten);
    is_same('[SN1] a rule without groups is left as it is', $byNumber(['action' => 'show']), ['action' => 'show']);

    // [SN2] The checkout: field 5 (Company) shows while field 4 (customer type) is Business.
    $companyRule = ['match' => 'all', 'action' => 'show', 'rules' => [leaf('4.value', 'business')]];
    $fields = [checkout_field(4, 'customer_type'), checkout_field(5, 'company', $companyRule)];
    $renamed = [checkout_field(4, 'kind'), checkout_field(5, 'company_name', $companyRule)];

    is_same(
        '[SN2] ★ the rule on field 4 hides field 5 while 4 is Private, shows it while 4 is Business',
        [
            SubmitAuthority::hiddenFields(fields: $fields, values: ['customer_type' => 'private', 'company' => 'Acme']),
            SubmitAuthority::hiddenFields(fields: $fields, values: ['customer_type' => 'business', 'company' => 'Acme']),
        ],
        [['company'], []],
    );
    is_same(
        '[SN2] ★ both keys changed: the rule answers the same, the hidden field named by its new key',
        [
            SubmitAuthority::hiddenFields(fields: $renamed, values: ['kind' => 'private', 'company_name' => 'Acme']),
            SubmitAuthority::hiddenFields(fields: $renamed, values: ['kind' => 'business', 'company_name' => 'Acme']),
        ],
        [['company_name'], []],
    );
    $invoiceRule = ['match' => 'all', 'action' => 'show', 'rules' => [leaf('invoice_differs.value', '1')]];
    $invoiceFields = [checkout_field(6, 'vat_number', $invoiceRule)];
    is_same(
        '[SN2] the checkout\'s invoice_differs is read by its name',
        [
            SubmitAuthority::hiddenFields(fields: $invoiceFields, values: [], extra: ['invoice_differs' => null]),
            SubmitAuthority::hiddenFields(fields: $invoiceFields, values: [], extra: ['invoice_differs' => '1']),
        ],
        [['vat_number'], []],
    );

    // [SN3] The product's fields: Colour (7) an option, Engraving (8) with a rule on Colour, and no keys.
    $colourRule = ['match' => 'all', 'action' => 'show', 'rules' => [leaf('7.value', 31)]];
    $colour = (object) ['id' => 7, 'type' => 'choice', 'show_on_listing' => 0, 'values' => [(object) ['id' => 31], (object) ['id' => 32]]];
    $engraving = (object) ['id' => 8, 'type' => 'text', 'show_on_listing' => 1, 'values' => [], 'params_decoded' => ['showon' => json_encode($colourRule)]];
    $item = (object) ['fields' => [$colour, $engraving], 'selectedOptionValueIds' => [31]];

    is_same('[SN3] ★ the state is filled under each field\'s number', array_keys(StateBagBuilder::fromItem($item)->all()), ['7.value', '8.value']);
    is_same('[SN3] ★ a card that does not draw the field the rule reads drops the field', ItemFieldsHelper::listingFieldIds($item), []);
    $colour->show_on_listing = 1;
    is_same('[SN3] ★ a card that draws it keeps both', ItemFieldsHelper::listingFieldIds($item), [7, 8]);
    is_same('[SN3] a drawn field without an input answers no rule', ItemFieldsHelper::listingFieldIds($item, [7]), [7]);

    // The guard of the product page: Engraving (8) after Colour (7), both options of the product.
    $guard = new \ReflectionMethod(ItemFieldsHelper::class, 'resolveEffectiveShowon');
    $kept = static function (array $rule) use ($guard): bool {
        $field = (object) ['id' => 8, 'values' => [], 'params_decoded' => [], 'config' => new \Joomla\Registry\Registry(['showon' => json_encode($rule)])];
        $guard->invoke(null, $field, [], [7 => ['role' => 1, 'rank' => 0], 8 => ['role' => 1, 'rank' => 1]]);

        return isset($field->params_decoded['showon']);
    };
    is_same(
        '[SN3] ★ a rule naming a field the product lacks is dropped and the field shows: a key left by the update (retired-field), a number of no field (2026); one on Colour is kept',
        [
            $kept(['match' => 'any', 'action' => 'show', 'rules' => [leaf('7.value', 31), ['match' => 'all', 'rules' => [leaf('retired-field.value', '1')]]]]),
            $kept(['match' => 'all', 'action' => 'show', 'rules' => [leaf('2026.value', 'y')]]),
            $kept(['match' => 'all', 'action' => 'show', 'rules' => [leaf('7.value', 31)]]),
        ],
        [false, false, true],
    );

    // [SN4] The words.
    $popup = [
        (object) ['id' => 7, 'display_name' => 'Colour', 'values' => [(object) ['id' => 31, 'display_name' => 'Red']]],
        (object) ['id' => 8, 'display_name' => 'Engraving', 'values' => []],
    ];
    $summary = ShowonSummary::forItemFields(rule: $colourRule, fields: $popup);
    is_same('[SN4] ★ a product\'s popup names the field the rule reads by its name, the value by its name', [str_contains($summary, 'Colour'), str_contains($summary, 'Red'), str_contains($summary, '7.value')], [true, true, false]);
    $lists = ShowonSummary::globalSummaries(fields: [
        (object) ['id' => 4, 'name' => 'Customer type', 'params' => '{}'],
        (object) ['id' => 5, 'name' => 'Company', 'params' => json_encode(['showon' => json_encode($companyRule)])],
    ]);
    is_same('[SN4] ★ the fields\' list names it by its name, only the field with a rule has a summary', [array_keys($lists), str_contains($lists[5] ?? '', 'Customer type')], [[5], true]);
    $orphan = ShowonSummary::forItemFields(rule: $colourRule, fields: [$popup[1]]);
    is_same('[SN4] a field neither carries is named by its number', [str_contains($orphan, '#7'), str_contains($orphan, '7.value')], [true, false]);

    // [SN5] The markup.
    is_same('[SN5] ★ a product\'s field puts its number in data-showon-name', str_contains(Surfaces::showonAttr($engraving), ' data-showon-name="8"'), true);
    is_same('[SN5] ★ a checkout field puts its number in data-showon-name', str_contains($texts['FormFieldsPlugin'], "setAttribute('showonname', (string) (int) \$field->id)"), true);
    is_same('[SN5] ★ a filter puts its field\'s number in data-showon-name', str_contains($texts['filters'], "data-showon-name=\"' . (int) \$fieldId"), true);

    echo "\nshowon-numbers: {$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}

namespace Joomla\CMS\Installer {
    /** The installer's parent class: only the class the script extends, nothing of it is run here. */
    class InstallerScript
    {
    }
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
