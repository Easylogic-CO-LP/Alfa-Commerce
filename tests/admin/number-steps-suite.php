<?php

/**
 * A NUMBER WITH DECIMALS TAKES EVERY NUMBER FROM ITS MINIMUM UP.
 *
 * Joomla's number field reads a step as a number: with none it draws step="1", and step="any" becomes 0, drawn as no
 * step, which the browser also takes as 1. The browser then takes only whole steps from the minimum. The standard
 * shipping method's price rows had min="0.01" and no step, so the validate engine refused 0 (each new row's value, and
 * "0 to 0, no limit"), 5 and 50: a free row from 50, the method's own way to ship free over an amount, could not be
 * saved. The payment method's fee (step="any") refused 2.50, the product's measures (min="0") 0.5 kg. These fields are
 * now the component's decimal field, which keeps step="any".
 *
 *   [NS1] ★ the standard shipping method's price rows (cost, amount from and to, the weight and size limits),
 *         drawn by Joomla from the plugin's params.xml as the method's edit screen draws them, checked in Chrome by
 *         the shop's validate engine as a save checks them: 0, 5, 50 and 5.25 pass and -1 is refused in each; a row
 *         of cost 0 from 50, the rest 0, is saved.
 *   [NS2] ★ the same for the payment method's fee (an amount, a percent up to 100) and the product's width, height,
 *         depth and weight: decimals pass, a negative is refused, a percent over 100 too.
 *   [NS3] ★ why: Joomla's number field draws step="any" as no step, and from min 0 the engine refuses 5.25 there; the
 *         decimal field draws step="any" and takes it, with the keyboard with a decimal point on a phone.
 *   [NS4] ★ the sweep: in every form of the package (the component's forms and settings, the package's modules and
 *         plugins, as its manifest lists them) no number field says step="any", none has a decimal minimum without a
 *         step, and every field typed for money or a measure that is not read only takes decimals.
 *   [NS5] the show-on builder's range boxes take decimals.
 *
 * Joomla is not booted: its forms load the fields from the package's XML files as a site does (their own
 * addfieldprefix), each field's own layout draws it; the words are their keys (a stand-in of Text). Nothing is written
 * to a shop.
 *
 *   php tests/admin/number-steps-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/number-steps-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Joomla\CMS\Language {
    // The words: each key as itself.
    final class Text
    {
        public static function _($key, $jsSafe = false, $interpretBackSlashes = true, $script = false): string
        {
            return (string) $key;
        }

        public static function sprintf($key, ...$values): string
        {
            return $key . ':' . implode('|', array_map('strval', $values));
        }

        public static function alt($string, $alt, $jsSafe = false, $interpretBackSlashes = true, $script = false): string
        {
            return (string) $string;
        }
    }
}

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

    $loader = require $docroot . '/libraries/vendor/autoload.php';
    // The repository's root, or the installed component's administrator folder, which holds the tests.
    $root = \dirname(__DIR__, 2);
    $installed = !is_dir($root . '/administrator/src');
    // Where a file named by its place in the repository is: there, or where Joomla installs it.
    $path = static function (string $file) use ($root, $installed, $docroot): string {
        if (!$installed) {
            return $root . '/' . $file;
        }

        return match (true) {
            str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
            str_starts_with($file, 'site/') => $docroot . '/components/com_alfa/' . substr($file, \strlen('site/')),
            str_starts_with($file, 'media/') => $docroot . '/media/com_alfa/' . substr($file, \strlen('media/')),
            str_starts_with($file, 'plugins/') || str_starts_with($file, 'modules/') => $docroot . '/' . $file,
            default => $root . '/' . $file,
        };
    };
    $loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $path('administrator/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Site\\', $path('site/src'));
    \define('JPATH_ROOT', $docroot);
    \define('JPATH_ADMINISTRATOR', $docroot . '/administrator');
    \define('JPATH_SITE', $docroot);

    require_once $path('tests/harness/HeadlessChrome.php');
    require_once $path('tests/harness/InstallCompare.php');

    use Joomla\CMS\Factory;
    use Joomla\CMS\Form\Form;
    use Joomla\CMS\Form\FormField;
    use Joomla\Database\DatabaseInterface;

    // A field Joomla makes is handed the database; none of these reads it. SQLite in memory stands in for it.
    $container = new \Joomla\DI\Container();
    $container->share(DatabaseInterface::class, new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']));
    Factory::$container = $container;

    $pass = 0;
    $fail = 0;
    $unmeasured = [];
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

    echo "A number with decimals takes every number from its minimum up\n" . str_repeat('=', 70) . "\n";

    // The fields of a form, drawn as Joomla draws them: the form loads its XML (its addfieldprefix included), each
    // field is made by its type and drawn by its own layout, Joomla's or the component's. $inner names a subform whose
    // rows are the form (the price rows): its <form>, as Joomla's subform loads it.
    $draw = static function (string $source, array $names, ?string $inner = null) use ($docroot, $path): array {
        $xml = new SimpleXMLElement(is_file($source) ? (string) file_get_contents($source) : $source);

        // A subform's rows: its <form> as a document of its own, as Joomla's subform loads it (a form never finds a
        // field inside another field's form).
        if ($inner !== null) {
            $rows = $xml->xpath('//field[@name="' . $inner . '"]/form')[0] ?? null;
            $xml = new SimpleXMLElement($rows instanceof SimpleXMLElement ? (string) $rows->asXML() : '<form/>');
        }

        $form = new Form('number-steps-' . md5($source . $inner));
        $form->setCurrentUser(new \Joomla\CMS\User\User());
        $form->load($xml);
        $drawn = [];

        foreach ($names as $name) {
            $field = $form->getField($name);

            if (!$field instanceof FormField) {
                $drawn[$name] = ['class' => 'none', 'html' => ''];
                continue;
            }

            $layout = (string) (new ReflectionProperty(FormField::class, 'layout'))->getValue($field);
            $file = str_starts_with($layout, 'joomla.')
                ? $docroot . '/layouts/' . str_replace('.', '/', $layout) . '.php'
                : $path('administrator/layouts/' . str_replace('.', '/', $layout) . '.php');
            $displayData = (new ReflectionMethod($field, 'getLayoutData'))->invoke($field);
            $html = (static function (array $displayData, string $file): string {
                ob_start();
                include $file;

                return (string) ob_get_clean();
            })($displayData, $file);
            $drawn[$name] = ['class' => $field::class, 'html' => $html];
        }

        return $drawn;
    };
    $shipping = $draw($path('plugins/alfa-shipments/standard/params/params.xml'), ['cost', 'amount-start', 'amount-end', 'weight-max', 'width-max', 'height-max', 'depth-max'], 'costs');
    $payment = $draw($path('administrator/forms/payment.xml'), ['fee_amount', 'fee_percent']);
    $item = $draw($path('administrator/forms/item.xml'), ['width', 'height', 'depth', 'weight']);
    $why = $draw('<form><field name="joomla" type="number" min="0" step="any"/>'
        . '<field name="decimal" type="decimal" min="0" step="any" addfieldprefix="Alfa\\Component\\Alfa\\Administrator\\Field"/></form>', ['joomla', 'decimal']);

    // One page: every field in a form the shop's validate engine guards, as the edit screens' forms are.
    $boxes = '';

    foreach (['shipping' => $shipping, 'payment' => $payment, 'item' => $item, 'why' => $why] as $group => $fields) {
        foreach ($fields as $name => $field) {
            $boxes .= '<div data-box="' . $group . ':' . $name . '">' . $field['html'] . "</div>\n";
        }
    }

    $engine = (string) file_get_contents($path('media/js/site/validate/validate-engine.js'));
    $page = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'
        . '<form class="form-validate" id="number-steps" action="about:blank"><input type="hidden" name="task" value="shipment.save">'
        . $boxes . '</form><script>' . $engine . '</script></body></html>';
    // In the page: each box's values as the engine checks them on a save, and whether the price row is saved.
    $measure = <<<'JS'
        (() => { try {
            const form = document.getElementById('number-steps');
            const engine = form.__alfaValidateEngine;
            const values = ['0', '5', '50', '5.25', '0.5', '2.50', '100', '101', '-1'];
            const out = { engine: !!engine, boxes: {}, attributes: {} };

            if (!engine) {
                return out;
            }

            form.querySelectorAll('[data-box]').forEach((box) => {
                const input = box.querySelector('input');
                const key = box.getAttribute('data-box');

                if (!input) {
                    out.boxes[key] = 'no input';
                    return;
                }

                out.attributes[key] = { step: input.getAttribute('step'), min: input.getAttribute('min'), inputmode: input.getAttribute('inputmode') };
                out.boxes[key] = {};
                values.forEach((value) => {
                    input.value = value;
                    out.boxes[key][value] = engine.check(input);
                });
                input.value = '0';
            });

            // A save of the shipping row: cost 0 from 50, the rest 0 (no limit); the other boxes as they start.
            form.querySelector('[data-box="shipping:amount-start"] input').value = '50';
            let prevented = null;
            form.addEventListener('submit', (event) => {
                prevented = event.defaultPrevented;
                event.preventDefault();
            });
            form.requestSubmit();
            out.saved = prevented === false;

            return out;
        } catch (error) {
            return { error: String(error && error.stack || error) };
        } })()
        JS;
    $measured = HeadlessChrome::binary() === '' ? null : HeadlessChrome::session($page, static fn (HeadlessChromeTab $tab): mixed => $tab->evaluate($measure));
    $boxesOf = static function (string $group, array $values) use ($measured): array {
        $read = [];

        foreach ((array) ($measured['boxes'] ?? []) as $key => $results) {
            if (str_starts_with((string) $key, $group . ':')) {
                // In the order asked: a script's object lists its whole-number keys first.
                $read[substr((string) $key, \strlen($group) + 1)] = \is_array($results)
                    ? array_combine($values, array_map(static fn (string $value): mixed => $results[$value] ?? null, $values))
                    : $results;
            }
        }

        return $read;
    };
    $all = static fn (array $names, mixed $result): array => array_fill_keys($names, $result);

    echo "\nNS1 the standard shipping method's price rows\n";

    if ($measured === null) {
        $unmeasured[] = '[NS1] to [NS3]: no Chrome';
    } else {
        $rows = ['cost', 'amount-start', 'amount-end', 'weight-max', 'width-max', 'height-max', 'depth-max'];
        $check('[NS1] ★ each is the component\'s decimal field, as the plugin\'s params.xml names it', array_map(static fn (array $field): string => $field['class'], $shipping), $all($rows, 'Alfa\\Component\\Alfa\\Administrator\\Field\\DecimalField'));
        $check('[NS1] ★ the validate engine guards the form', [$measured['engine'] ?? null, $measured['error'] ?? null], [true, null]);
        $check('[NS1] ★ 0, 5, 50 and 5.25 pass in each, -1 is refused', $boxesOf('shipping', ['0', '5', '50', '5.25', '-1']), $all($rows, ['0' => true, '5' => true, '50' => true, '5.25' => true, '-1' => false]));
        $check('[NS1] ★ a row of cost 0 from 50, the rest 0, is saved', $measured['saved'] ?? null, true);

        echo "\nNS2 the payment method's fee and the product's measures\n";
        $check('[NS2] ★ the fee: an amount takes 2.50 and 5.25, a percent up to 100; a negative and a percent over 100 are refused', $boxesOf('payment', ['0', '2.50', '5.25', '100', '101', '-1']), [
            'fee_amount' => ['0' => true, '2.50' => true, '5.25' => true, '100' => true, '101' => true, '-1' => false],
            'fee_percent' => ['0' => true, '2.50' => true, '5.25' => true, '100' => true, '101' => false, '-1' => false],
        ]);
        $check('[NS2] ★ the product\'s width, height, depth and weight take 0.5 and 5.25, a negative is refused', $boxesOf('item', ['0', '0.5', '5.25', '-1']), $all(['width', 'height', 'depth', 'weight'], ['0' => true, '0.5' => true, '5.25' => true, '-1' => false]));

        echo "\nNS3 why\n";
        $check('[NS3] ★ Joomla\'s number field draws step="any" as no step and refuses 5.25 from min 0; the decimal field draws it, takes 5.25, and asks a phone for a decimal point', [
            $measured['attributes']['why:joomla'] ?? null,
            $measured['boxes']['why:joomla']['5.25'] ?? null,
            $measured['attributes']['why:decimal'] ?? null,
            $measured['boxes']['why:decimal']['5.25'] ?? null,
        ], [['step' => null, 'min' => '0', 'inputmode' => 'numeric'], false, ['step' => 'any', 'min' => '0', 'inputmode' => 'decimal'], true]);
    }

    echo "\nNS4 the sweep\n";
    // The package's forms: the component's, and the package's own modules and plugins as its manifest lists them.
    $globs = [$path('administrator/config.xml'), $path('administrator/forms/*.xml'), $path('site/forms/*.xml'), $path('site/tmpl/*/*.xml')];

    foreach (InstallCompare::ownExtensions(root: $installed ? $docroot : $root, repository: !$installed) as $extension) {
        array_push($globs, $extension['folder'] . '/*.xml', $extension['folder'] . '/forms/*.xml', $extension['folder'] . '/params/*.xml', $extension['folder'] . '/tmpl/*.xml');
    }

    $numbers = [];

    foreach (array_unique($globs) as $glob) {
        foreach (glob($glob) ?: [] as $file) {
            $xml = @simplexml_load_file($file);

            foreach ($xml ? $xml->xpath('//field') : [] as $field) {
                $type = strtolower((string) $field['type']);

                if (\in_array($type, ['number', 'decimal', 'ordermoney'], true)) {
                    $numbers[] = [
                        'where' => basename(\dirname($file)) . '/' . basename($file) . ' ' . (string) $field['name'],
                        'name' => (string) $field['name'],
                        'type' => $type,
                        'min' => isset($field['min']) ? (string) $field['min'] : null,
                        'step' => isset($field['step']) ? (string) $field['step'] : null,
                        'readonly' => (string) $field['readonly'] === 'true',
                    ];
                }
            }
        }
    }

    $numericStep = static fn (?string $step): bool => $step !== null && is_numeric($step) && (float) $step > 0;
    $check('[NS4] the forms are read: the number fields of the component, its modules and its plugins (' . \count($numbers) . ')', [
        \count($numbers) > 60,
        \count(array_filter($numbers, static fn (array $field): bool => str_starts_with($field['where'], 'params/params.xml cost'))),
    ], [true, 1]);
    $check('[NS4] ★ no number field says step="any": Joomla draws it as no step, whole numbers only', array_column(array_filter($numbers, static fn (array $field): bool => $field['type'] === 'number' && strtolower((string) $field['step']) === 'any'), 'where'), []);
    $check('[NS4] ★ no number field has a decimal minimum without a step', array_column(array_filter($numbers, static fn (array $field): bool => $field['type'] === 'number'
        && $field['min'] !== null && is_numeric($field['min']) && floor((float) $field['min']) !== (float) $field['min'] && !$numericStep($field['step'])), 'where'), []);
    // Named for money or a measure, but whole numbers: a share in percent, a picture's pixels, a tree's levels.
    $whole = ['price_audit_large_share', 'media_thumbnail_width', 'media_thumbnail_height', 'subcatecory_depth'];
    $check('[NS4] ★ every field for money or a measure that is not read only takes decimals: the decimal field, an order\'s money, or a step of a decimal', array_column(array_filter($numbers, static fn (array $field): bool => !$field['readonly']
        && preg_match('/(^|[_-])(cost|amount|price|fee|weight|width|height|depth)([_-]|$)/', $field['name']) === 1 && !\in_array($field['name'], $whole, true)
        && $field['type'] === 'number' && !($numericStep($field['step']) && floor((float) $field['step']) !== (float) $field['step'])), 'where'), []);

    echo "\nNS5 the show-on builder\n";
    $builder = (string) file_get_contents($path('media/js/admin/showon-builder.js'));
    $check('[NS5] the range boxes take any number, decimals included', (bool) preg_match("/function numberInput\\(role, val\\) \\{[^}]*i\\.type = 'number';\\s*i\\.step = 'any';/", $builder), true);

    echo "\nnumber steps: {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
}
