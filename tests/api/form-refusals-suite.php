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

use Alfa\Component\Alfa\Administrator\Service\FormRefusals;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

// The language the sentences are said in (no file of it is here: a sentence is its key, with what it names), and the
// visitor the form's fields are made for: Joomla's site application, made without its request, holding a guest.
Factory::$language = new Language('en-GB');
$application = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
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
    str_contains($guards, "} catch (InvalidParameterException \$invalid) { \$refusals = \$validated !== null ? FormRefusals::of(form: \$validated['form'], data: \$validated['data']) : []; throw \$refusals !== [] ? new RefusalsException(refusals: \$refusals) : \$invalid;"),
    str_contains($guards, "if (\\in_array(\$failed->getMessage(), array_map(static fn (Refusal \$refusal): string => \$refusal->sentence, \$refusals), true)) { throw new RefusalsException(refusals: \$refusals); } throw \$failed;"),
], [true, true]);
$check('[FR2] ★ the controller answers the refusals with its one answer, and the product\'s graph refusal is one of them', [
    str_contains($guards, '} catch (RefusalsException $e) { return $this->refuse(refusals: $e->refusals); }'),
    str_contains($graph, 'final class ItemGraphRefusedException extends RefusalsException'),
], [true, true]);

echo "\nform refusals: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
