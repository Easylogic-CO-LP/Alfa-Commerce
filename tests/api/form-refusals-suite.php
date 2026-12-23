<?php

/**
 * A WRITE THE FORM'S RULES REFUSE NAMES EACH FIELD: 422, ONE ERROR PER FIELD AT ITS NAME, FROM ONE PLACE.
 *
 * Joomla's API answered a write its form's rules refuse 400, with up to three sentences and no field (its
 * ApiController::save(), InvalidParameterException). Every Alfa Commerce resource saves through HasApiGuards::save(),
 * which now answers it 422, one error per field with its JSON pointer, as every other refusal of Alfa Commerce's
 * (AnswersFromServices::refuse()): the fields are named by FormRefusals, on the form and the data the model validated,
 * as its validate() hands them to the plugins (the coordinator's call on the owner's 28 of 11 Dec).
 *
 *   [FR1] ★ the form's rules, field by field, as Joomla's form asks them: a required field left out, a value its rule
 *         does not take, a field of a group (its pointer through the group), a field the form disables that the data
 *         sends; each a refusal at its name with the form's own sentence, in the form's order; data every field takes
 *         gives none.
 *   [FR2] ★ the one place: the shared save watches the model's validation (onContentBeforeValidateData, last of all,
 *         removed after the save) and answers a refusal by the form's rules with the refusals of FormRefusals, a
 *         disabled field the form throws too; a refusal the form's rules do not explain keeps core's answer; the
 *         controller answers the refusals with its one answer, and the product's graph refusal is one of them.
 *   [FR3] ★ a refusal leads its sentence with its place once: not again when the sentence already names it first.
 *   [FR4] ★ a line's pricing states the field it refuses (LinePricing), so an order line's write answers at it.
 *   [FR5] ★ every field refusal of every layer states its field, so the answer is 422 at it whichever made it: the
 *         API's own checks, a model's validate() and save(), a table's check() (carried into the model's errors by
 *         AlfaAdminModel), the shared save asking the model's stated refusal first on the validate path, and those that
 *         answered 409 (a SKU another unit holds, taken; a line's product, locked; a webhook's stored address, invalid;
 *         a stock line's unit it cannot take, at the field that names it, item_id or sku, with its own code; a test
 *         e-mail with nothing for its recipient, invalid), and a stock line's location that does not exist, at its
 *         location_id (at the line before); and every 400 the API still answers is a query parameter's (a malformed
 *         request keeps its status).
 *   [FR6] ★ a table's check states the field it refuses, run on the table without its database: a currency's code and
 *         its decimal places, a discount's value, a cart rule's action_value, a place's two-letter code; each 422 at
 *         the field the form and the API name it by.
 *
 * The REST answers themselves (status, pointer, nothing saved) on a few resources are proven by
 * tests/api/rest-creates-suite.php [RC2] and [RC5], and on an order's delivery details by
 * tests/api/order-one-call-rest-suite.php [OC8] and [OC9].
 *
 * Joomla's libraries with no database: a form of the suite's own, Joomla's fields and rules.
 *
 *   php tests/api/form-refusals-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/form-refusals-suite.php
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
$adminRoot = $installed ? $component : $component . '/administrator';
$siteRoot = $installed ? $docroot . '/components/com_alfa' : $component . '/site';
$apiRoot = $installed ? $docroot . '/api/components/com_alfa' : $component . '/api';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($adminRoot . '/src/Service/FormRefusals.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot);
require $docroot . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminRoot . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteRoot . '/src');

use Alfa\Component\Alfa\Administrator\Service\FormRefusals;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Table\CartruleTable;
use Alfa\Component\Alfa\Administrator\Table\CurrencyTable;
use Alfa\Component\Alfa\Administrator\Table\DiscountTable;
use Alfa\Component\Alfa\Administrator\Table\PlaceTable;
use Joomla\Application\AbstractApplication;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\User;
use Joomla\Event\Dispatcher;
use Joomla\Registry\Registry;

// The language the sentences are said in (no file of it is here: a sentence is its key, with what it names), and the
// visitor the form's fields are made for: Joomla's site application, made without its request, holding a guest and a
// configuration of its own, as a suite's application has one: the runner's MailOff tells it mail is off (build 98).
Factory::$language = new Language('en-GB');
$application = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
(new \ReflectionProperty(AbstractApplication::class, 'config'))->setValue($application, new Registry());
(new \ReflectionProperty(CMSApplication::class, 'language'))->setValue($application, Factory::$language);
$application->loadIdentity(new User());
Factory::$application = $application;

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

/** The refusals as the answer names them: its pointer, its code and its sentence. */
$named = static fn (array $refusals): array => array_map(static fn (Refusal $refusal): array => [$refusal->pointer, $refusal->code, $refusal->sentence, $refusal->status], $refusals);

echo "A write the form's rules refuse names each field\n" . str_repeat('=', 70) . "\n";

// ── FR1 ─────────────────────────────────────────────────────────────────────
echo "FR1 the form's rules, field by field\n";
$form = new Form('form_refusals_suite');
$form->load(<<<'XML'
<form>
    <fieldset name="main">
        <field name="value" type="number" label="FR_VALUE" required="true"/>
        <field name="email" type="email" label="FR_EMAIL" validate="email"/>
        <field name="created_by" type="text" label="FR_CREATED_BY" disabled="true"/>
        <field name="note" type="text" label="FR_NOTE"/>
    </fieldset>
    <fields name="params">
        <fieldset name="look">
            <field name="mode" type="list" label="FR_MODE" validate="options">
                <option value="light">FR_LIGHT</option>
                <option value="dark">FR_DARK</option>
            </field>
        </fieldset>
    </fields>
</form>
XML);
$sent = ['email' => 'not an address', 'created_by' => '7', 'note' => 'Kept', 'params' => ['mode' => 'grey']];
$refused = FormRefusals::of(form: $form, data: $sent);
// What Joomla's form says of the same data, the disabled field aside (the form throws that one, not collects it).
$joomla = clone $form;
$joomla->validate($joomla->filter(array_diff_key($sent, ['created_by' => true])));
$said = array_map(static fn (\Throwable $error): string => $error->getMessage(), $joomla->getErrors());
$check('[FR1] ★ each field the rules refuse, at its name, in the form\'s order: the required value left out, the address, the disabled field sent, the group\'s field', array_map(
    static fn (Refusal $refusal): array => [$refusal->pointer, $refusal->code, $refusal->status],
    $refused,
), [
    ['/value', FormRefusals::CODE, Refusal::INVALID], ['/email', FormRefusals::CODE, Refusal::INVALID],
    ['/created_by', FormRefusals::CODE, Refusal::INVALID], ['/params/mode', FormRefusals::CODE, Refusal::INVALID],
]);
$check('[FR1] ★ each with Joomla\'s own sentence for it, the disabled field\'s as Joomla throws it', array_map(static fn (Refusal $refusal): string => $refusal->sentence, $refused), [
    $said[0] ?? '', $said[1] ?? '', Text::sprintf('JLIB_FORM_VALIDATE_FIELD_INVALID', Text::_('FR_CREATED_BY')), $said[2] ?? '',
]);
// The disabled field sent: Joomla's form throws, and the shared save knows the throw by this sentence.
$thrown = '';

try {
    (clone $form)->validate($form->filter($sent));
} catch (\RuntimeException $e) {
    $thrown = $e->getMessage();
}

$check('[FR1] ★ Joomla\'s form throws the disabled field sent in the same sentence', $thrown, $refused[2]->sentence ?? null);
$check('[FR1] ★ data every field takes gives none', FormRefusals::of(form: $form, data: ['value' => '12', 'email' => 'test@easylogic.gr', 'note' => 'Kept', 'params' => ['mode' => 'dark']]), []);

// ── FR2 ─────────────────────────────────────────────────────────────────────
echo "FR2 the one place\n";
$guards = (string) preg_replace('/\s+/', ' ', (string) file_get_contents($apiRoot . '/src/Controller/HasApiGuards.php'));
$graph = (string) file_get_contents($apiRoot . '/src/Controller/ItemGraphRefusedException.php');
$check('[FR2] ★ the shared save watches the model\'s validation, last of all, and stops watching after the save', [
    str_contains($guards, "\$dispatcher->addListener('onContentBeforeValidateData', \$watch, Priority::MIN);"),
    str_contains($guards, "} finally { \$dispatcher->removeListener('onContentBeforeValidateData', \$watch); \$this->alfaModelsOfSave = null; }"),
], [true, true]);
$check('[FR2] ★ a refusal by the form\'s rules is answered with FormRefusals\' refusals, a disabled field the form throws too; one they do not explain keeps core\'s answer', [
    str_contains($guards, "\$refusals = \$validated !== null ? FormRefusals::of(form: \$validated['form'], data: \$validated['data']) : []; throw \$refusals !== [] ? new RefusalsException(refusals: \$refusals) : \$invalid;"),
    str_contains($guards, "return \\in_array(\$stopped->getMessage(), \$sentences, true) ? new RefusalsException(refusals: \$refusals) : null;"),
], [true, true]);
$check('[FR2] ★ the controller answers the refusals with its one answer, and the product\'s graph refusal is one of them', [
    str_contains($guards, '} catch (RefusalsException $e) { return $this->refuse(refusals: $e->refusals); }'),
    str_contains($graph, 'final class ItemGraphRefusedException extends RefusalsException'),
], [true, true]);

// ── FR3 ─────────────────────────────────────────────────────────────────────
echo "FR3 a sentence led by its place once\n";
$check('[FR3] ★ a sentence that names its place first is not led again; one that does not is led by it, a list\'s row as [n]', [
    (new Refusal(code: 'invalid', sentence: 'quantity must be a whole number of 1 or more', pointer: '/quantity'))->placed(),
    (new Refusal(code: 'invalid', sentence: 'note: send text, or leave it out.', pointer: '/note'))->placed(),
    (new Refusal(code: 'invalid', sentence: 'Field required: Value', pointer: '/value'))->placed(),
    (new Refusal(code: 'invalid', sentence: 'Too long.', pointer: '/media/0/alt'))->placed(),
    (new Refusal(code: 'invalid', sentence: 'quantityless words', pointer: '/quantity'))->placed(),
], ['quantity must be a whole number of 1 or more', 'note: send text, or leave it out.', 'value: Field required: Value', 'media[0].alt: Too long.', 'quantity: quantityless words']);

// ── FR4 ─────────────────────────────────────────────────────────────────────
echo "FR4 a line's pricing states its field\n";
$pricing = static function (array $payload): array {
    try {
        \Alfa\Component\Alfa\Administrator\Service\Order\LinePricing::fromPayload(payload: $payload);
    } catch (\Alfa\Component\Alfa\Administrator\Service\RefusedException $e) {
        return [$e->refusal->pointer, $e->refusal->status];
    }

    return ['read', 0];
};
$check('[FR4] ★ each refusal of a line\'s pricing at its field, 422', [
    $pricing(['manual_discount_percent' => 150]),
    $pricing(['manual_discount_scope' => 'sideways']),
    $pricing(['unit_price_tax_incl' => '9.00']),
    $pricing(['discount_percent' => '10']),
], [['/manual_discount_percent', 422], ['/manual_discount_scope', 422], ['/unit_price_tax_incl', 422], ['/discount_percent', 422]]);

// ── FR5 ─────────────────────────────────────────────────────────────────────
echo "FR5 every layer states its field\n";
$source = static fn (string $file): string => (string) preg_replace('/\s+/', ' ', (string) @file_get_contents($file));
$stated = [
    // The API's own checks.
    'api: a document\'s void reason' => [$apiRoot . '/src/Controller/DocumentsController.php', ["sentence: 'reason is required to void a document', pointer: '/reason'", "sentence: 'reason must be 500 characters or fewer', pointer: '/reason'"]],
    'api: a media row\'s description' => [$apiRoot . '/src/Controller/HasApiGuards.php', ["pointer: \$at . '/alt'"]],
    'api: an order operation\'s fields' => [$apiRoot . '/src/Controller/OrderopsController.php', ["pointer: '/quantity'", "pointer: '/amount'", "pointer: '/id_shipment_method'", "pointer: '/id_order_status'", "pointer: '/shipping_tax_rate'", "pointer: '/id_item'", "pointer: '/' . \$field", "pointer: '/id_payment_method'", "pointer: '/' . \$key"]],
    'api: an order\'s details sections' => [$apiRoot . '/src/Controller/OrdersController.php', ["pointer: '/' . \$section", "pointer: '/invoice_differs'", "pointer: '/alfa_form_fields_billing'"]],
    'api: a product copy\'s form' => [$apiRoot . '/src/Controller/ItemsController.php', ['$refusals = FormRefusals::of(form: $form, data: $data);']],
    // A model's validate().
    'validate: an order\'s currency' => [$adminRoot . '/src/Model/OrderModel.php', ["Text::sprintf('COM_ALFA_ORDER_ERROR_CURRENCY_NOT_PUBLISHED', \$shown), pointer: '/id_currency');", '} catch (RefusedException $e) { $this->setError(RefusedException::ofModel(refusal: $e->refusal)); return false; }']],
    // A model's save().
    'save: a currency' => [$adminRoot . '/src/Model/CurrencyModel.php', ["refuseField(pointer: '/format_pattern'", "refuseField(pointer: '/decimal_place'", "refuseField(pointer: '/state'"]],
    'save: a category' => [$adminRoot . '/src/Model/CategoryModel.php', ["refuseField(pointer: '/parent_id'", "refuseField(pointer: '/media'", "refuseField(pointer: \$aliasClashes['at']"]],
    'save: a manufacturer' => [$adminRoot . '/src/Model/ManufacturerModel.php', ["refuseField(pointer: \$aliasClashes['at']", "refuseField(pointer: '/media'"]],
    'save: a cart rule' => [$adminRoot . '/src/Model/CartruleModel.php', ["refuseField(pointer: '/groups'", "refuseField(pointer: '/min_amount'", "refuseField(pointer: '/groups/' . (\$position - 1)", "pointer: '/groups/' . (\$position - 1) . '/conditions/' . (\$row - 1) . '/type'"]],
    'save: a discount' => [$adminRoot . '/src/Model/DiscountModel.php', ["refuseField(pointer: '/categories'", "refuseField(pointer: '/' . \$list"]],
    'save: a document type' => [$adminRoot . '/src/Model/DocumenttypeModel.php', ["refuseField(pointer: '/corrects'"]],
    'save: a checkout field' => [$adminRoot . '/src/Model/FormfieldModel.php', ["refuseField(pointer: '/field_name'", "refuseField(pointer: '/value'"]],
    'save: a product field' => [$adminRoot . '/src/Model/ItemfieldModel.php', ["refuseField(pointer: '/categories'", "refuseField(pointer: '/values'"]],
    'save: a location' => [$adminRoot . '/src/Model/LocationModel.php', ["refuseField(pointer: '/is_default'", "refuseField(pointer: '/state'"]],
    'save: a page section' => [$adminRoot . '/src/Model/PagesectionModel.php', ["refuseField(pointer: '/translations/' . MultilingualHelper::normaliseTag(tag: \$code) . '/title'", "refuseField(pointer: '/' . \$categoryRefusal[0]"]],
    'save: a label' => [$adminRoot . '/src/Model/LabelModel.php', ["refuseField(pointer: '/' . \$categoryRefusal[0]"]],
    // The category lists a page section and a label share: the refusal names the list it is of.
    'save: the categories of a page section or a label' => [$adminRoot . '/src/Service/Catalog/CategoryScope.php', [
        "const FIELD_CATEGORIES = 'categories';", "const FIELD_EXCLUDED = 'excluded_categories';",
        'foreach ([self::FIELD_CATEGORIES => $this->categories, self::FIELD_EXCLUDED => $this->excluded] as $field => $table) { $refusal = ',
        'if ($refusal !== null) { return [$field, $refusal]; }',
    ]],
    'save: a payment method' => [$adminRoot . '/src/Model/PaymentModel.php', ["refuseField(pointer: '/' . \$field", "refuseField(pointer: '/categories'", "refuseField(pointer: '/media'"]],
    'save: a shipping method' => [$adminRoot . '/src/Model/ShipmentModel.php', ["refuseField(pointer: '/' . \$field", "refuseField(pointer: '/media'"]],
    'save: a method\'s plugin' => [$adminRoot . '/src/Model/Traits/LocksMethodTypeTrait.php', ["refuseField(pointer: '/type'"]],
    'save: a series' => [$adminRoot . '/src/Model/SeriesModel.php', ["refuseField(pointer: '/year_scoped'"]],
    'save: a tax' => [$adminRoot . '/src/Model/TaxModel.php', ["refuseField(pointer: '/categories'"]],
    'save: a webhook' => [$adminRoot . '/src/Model/WebhookModel.php', ["refuseField(pointer: '/topics'", "RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_WEBHOOK_ERROR_URL'"]],
    // A refusal that concerns one field answered 409 before: a SKU another unit holds, a line's product, a webhook's
    // stored address, a stock line's unit it cannot take (named by item_id or by sku), a test e-mail with nothing for
    // its recipient; now 422 at the field, the code saying the kind.
    'catalog: a SKU another unit holds' => [$adminRoot . '/src/Service/Catalog/SkuIndex.php', ["code: 'taken', sentence: Text::sprintf('COM_ALFA_SKU_IN_USE'", "pointer: '/sku', status: Refusal::INVALID,"]],
    'api: a product\'s SKU another unit holds' => [$apiRoot . '/src/Controller/ItemsController.php', ['if ($error instanceof RefusedException) { return new RefusedException(refusal: $error->refusal); }']],
    'api: a line\'s product' => [$apiRoot . '/src/Controller/OrderopsController.php', ["throw RefusedException::invalid(code: 'locked', sentence: 'A line", "add the new product', pointer: '/id_item');"]],
    'inventory: a stock line named by its SKU' => [$adminRoot . '/src/Service/Inventory/InventoryCommands.php', [
        '$this->refuse(code: $unit->code, sentence: $unit->sentence, pointer: $pointer . \'/sku\');',
    ]],
    'inventory: a unit a stock line named by item_id or by sku that takes no stock' => [$adminRoot . '/src/Service/Inventory/InventoryCommands.php', [
        '\'named_at\' => $at . (\\array_key_exists(\'sku\', $line) ? \'/sku\' : \'/item_id\'),',
        'pointer: $namedAt !== \'\' ? $namedAt : $pointer, status: $namedAt !== \'\' ? Refusal::INVALID : Refusal::CONFLICT,',
    ]],
    'inventory: a stock line\'s location that does not exist' => [$adminRoot . '/src/Service/Inventory/InventoryCommands.php', [
        'pointer: $invalid && $problem[\'named_at\'] !== \'\' ? $problem[\'pointer\'] . \'/location_id\' : $problem[\'pointer\'], status: $invalid ? Refusal::INVALID : Refusal::CONFLICT,',
    ]],
    'order status: a test e-mail with nothing for its recipient' => [$adminRoot . '/src/Service/Order/EmailService.php', [
        "throw RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_ORDEREMAIL_TEST_NO_CONTENT'), pointer: '/recipient');",
    ]],
    'api: a webhook saved as stored' => [$apiRoot . '/src/Controller/WebhooksController.php', [
        '$refusals = $valid === false ? FormRefusals::of(form: $form, data: $data) : []; if ($refusals !== []) { throw new RefusalsException(refusals: $refusals); }',
        'if ($error instanceof RefusedException) { throw $error; }',
    ]],
    'save: a product' => [$adminRoot . '/src/Model/ItemModel.php', ["pointer: '/categories'", "pointer: '/manufacturers'", "pointer: '/sections'", "pointer: '/labels'", "pointer: '/own_labels'", "pointer: '/media'", "pointer: '/prices'", "pointer: '/state'", "pointer: \$aliasClashes['at']", "pointer: \$ruleAt ?? '/quantity_min'"]],
    // A table's check(), carried into the model's errors.
    'check: a currency' => [$adminRoot . '/src/Table/CurrencyTable.php', ["pointer: '/code'", "pointer: '/decimal_place'"]],
    'check: a discount' => [$adminRoot . '/src/Table/DiscountTable.php', ["pointer: '/value'", "pointer: '/publish_down'", "pointer: '/new_products'", "pointer: '/new_days'"]],
    'check: a cart rule' => [$adminRoot . '/src/Table/CartruleTable.php', ["pointer: '/action_value'", "pointer: '/code'"]],
    'check: a document series' => [$adminRoot . '/src/Table/SeriesTable.php', ["pointer: '/doc_type'", "pointer: '/code'"]],
    'check: a page section' => [$adminRoot . '/src/Table/PagesectionTable.php', ["pointer: '/section_key'", "pointer: '/placement'", "pointer: '/access'", "pointer: '/publish_down'"]],
    'check: a label, a tax' => [$adminRoot . '/src/Table/LabelTable.php', ["pointer: '/publish_down'"]],
    'check: a place' => [$adminRoot . '/src/Table/PlaceTable.php', ["'/code2' : '/code3'", "pointer: '/subdivision_code'"]],
    'check: a method\'s or a field\'s plugin' => [$adminRoot . '/src/Table/PaymentTable.php', ["pointer: '/type'"]],
    'the carry and the validate path' => [$adminRoot . '/src/Model/AlfaAdminModel.php', ['$stated = $this->alfaTableError();', 'if ($stated instanceof RefusedException) { // Stated at a field by the table\'s check() or by a plugin. $this->setError(RefusedException::ofModel(refusal: $stated->refusal)); }']],
];
foreach ($stated as $path => [$file, $needles]) {
    $text = $source($file);
    $check('[FR5] ★ ' . $path . ': each refusal states its field', array_values(array_filter($needles, static fn (string $needle): bool => !str_contains($text, $needle))), []);
}
$check('[FR5] ★ on the validate path the shared save answers the refusal a model stated first, then the form\'s rules', str_contains($guards, '// else the form\'s. $stated = $this->stoppedSave(what: $what); if ($stated !== null) { throw $stated; } $refusals = $validated !== null ?'), true);
$left = [];

foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($apiRoot . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }

    preg_match_all('/new Save\(\s*(\'[^\']*|\(\$recipient[^\']*\'[^\']*)[^;]*?,\s*400(?:,\s*\$e)?\)/', $source($file->getPathname()), $found);

    foreach ($found[1] as $opening) {
        if (preg_match('/^(\'(filter|page|list)\[|\(\$recipient)/', $opening) !== 1) {
            $left[] = basename($file->getPathname()) . ': ' . substr($opening, 0, 60);
        }
    }
}

$check('[FR5] ★ every 400 the API still answers is a query parameter\'s', $left, []);

// ── FR6 ─────────────────────────────────────────────────────────────────────
echo "FR6 a table's check states its field\n";
/**
 * A table's check() on a row of the suite's own, the table made without its database (no column is read from it):
 * whether it passed, and the field and status its refusal states.
 *
 * @param class-string<Table> $class The table.
 * @param array<string, mixed> $row The row's values.
 */
$tableCheck = static function (string $class, array $row): array {
    $table = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    $table->setDispatcher(new Dispatcher());

    foreach ($row as $column => $value) {
        $table->{$column} = $value;
    }

    $checked = $table->check();
    $error = $table->getError(null, false);

    return $error instanceof RefusedException ? [$checked, $error->refusal->pointer, $error->refusal->status] : [$checked, get_debug_type($error), 0];
};
$check('[FR6] ★ a table\'s check states the field it refuses, 422 at the name the form and the API use', [
    'a currency code of four letters' => $tableCheck(CurrencyTable::class, ['code' => 'QQQQ', 'decimal_place' => 2]),
    'a currency of 12 decimal places' => $tableCheck(CurrencyTable::class, ['code' => 'EUR', 'decimal_place' => 12]),
    'a discount below zero' => $tableCheck(DiscountTable::class, ['value' => -1]),
    'a cart rule below zero' => $tableCheck(CartruleTable::class, ['discount_class' => 'cart', 'discount_base' => 'cart', 'action' => 'percent', 'action_value' => -1]),
    'a cart rule over 100 percent' => $tableCheck(CartruleTable::class, ['discount_class' => 'cart', 'discount_base' => 'cart', 'action' => 'percent', 'action_value' => 101]),
    'a place\'s two-letter code of one' => $tableCheck(PlaceTable::class, ['code2' => 'g', 'code3' => 'GRC']),
], [
    'a currency code of four letters' => [false, '/code', 422],
    'a currency of 12 decimal places' => [false, '/decimal_place', 422],
    'a discount below zero' => [false, '/value', 422],
    'a cart rule below zero' => [false, '/action_value', 422],
    'a cart rule over 100 percent' => [false, '/action_value', 422],
    'a place\'s two-letter code of one' => [false, '/code2', 422],
]);

echo "\nform refusals: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
