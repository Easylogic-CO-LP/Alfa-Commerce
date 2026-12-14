<?php

/**
 * A SUITE REFUSES A DOCROOT THAT RUNS ANOTHER COPY OF WHAT IT READS: ONE CHECK, IN THE HARNESS.
 *
 * Joomla reads an extension's files from the docroot. A suite run from the repository against a docroot holding
 * another install of them tests this copy's code against that install's files: field-values-save-reach-suite failed
 * 22 of 45 so, on a docroot whose forms/itemfield.xml had no Values tab. tests/harness/ThisCopy.php is the one check
 * every such suite makes (the suite names the parts it reads); these arms run it on docroots of their own, made in a
 * folder of this run's in the system's temp folder and removed when it ends.
 *
 *   [TC1] ★ a docroot whose component is another install, with an older forms/itemfield.xml (no Values tab), is
 *         refused: the process ends with 2 before the line after the check, and the message names the docroot's
 *         administrator/components/com_alfa and this copy's administrator folder to link it to
 *   [TC2] ★ a docroot whose parts are links to this copy runs: the line after the check is reached, nothing is said
 *   [TC3] each part compares its own folders: the site, the media, a plugin, a module with its media and one without
 *         media; a part linked and another not names only the other; a missing folder is not this copy's
 *   [TC4] installed, the copy is the component the suite runs from and its own docroot's folders: its docroot runs,
 *         another site's docroot is refused, naming every part
 *   [TC5] a part the check does not know stops the suite with the error that names the parts it knows
 *   [TC6] ★ the one check: the ten suites that read the docroot's copy call it, and no suite keeps a check of its own
 *
 *   php tests/setup/this-copy-suite.php
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/this-copy-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once \dirname(__DIR__) . '/harness/ThisCopy.php';

$tests = \dirname(__DIR__);
$harness = $tests . '/harness/ThisCopy.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "A suite refuses a docroot that runs another copy of what it reads\n" . str_repeat('=', 70) . "\n";

// The run's folder, removed when the run ends however it ends: a link is removed as a link, never followed.
$root = sys_get_temp_dir() . '/this-copy-' . bin2hex(random_bytes(3));
$remove = static function (string $path) use (&$remove): void {
    if (is_link($path) || is_file($path)) {
        unlink($path);

        return;
    }

    if (!is_dir($path)) {
        return;
    }

    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
        $remove($path . '/' . $entry);
    }

    rmdir($path);
};
register_shutdown_function(static function () use ($remove, $root): void {
    $remove($root);
});

$write = static function (string $file, string $content): void {
    if (!is_dir(\dirname($file))) {
        mkdir(\dirname($file), 0700, true);
    }

    file_put_contents($file, $content);
};
$link = static function (string $at, string $to): void {
    if (!is_dir(\dirname($at))) {
        mkdir(\dirname($at), 0700, true);
    }

    symlink($to, $at);
};

mkdir($root, 0700);
$root = (string) realpath($root);

// This copy as the repository holds it: the item field form with its Values tab, the harness, every part's folder.
$copy = $root . '/copy';
$newForm = "<form>\n    <fieldset name=\"values\">\n        <field name=\"values\" type=\"subform\" multiple=\"true\"/>\n    </fieldset>\n</form>\n";
$olderForm = "<form>\n    <fieldset name=\"details\">\n        <field name=\"field_name\" type=\"text\"/>\n    </fieldset>\n</form>\n";
$write($copy . '/administrator/src/Model/ItemfieldModel.php', "<?php\n");
$write($copy . '/administrator/forms/itemfield.xml', $newForm);
$write($copy . '/site/forms/filter_items.xml', "<form/>\n");
$write($copy . '/media/joomla.asset.json', "{}\n");
$write($copy . '/plugins/alfa-item-fields/choice/params/value.xml', "<form/>\n");
$write($copy . '/modules/mod_one/mod_one.php', "<?php\n");
$write($copy . '/modules/mod_one/media/one.css', "\n");
$write($copy . '/modules/mod_two/mod_two.php', "<?php\n");
$write($copy . '/tests/harness/ThisCopy.php', (string) file_get_contents($harness));

// A docroot holding another install of the component: an older forms/itemfield.xml, without the Values tab.
$older = $root . '/older';
$write($older . '/administrator/components/com_alfa/forms/itemfield.xml', $olderForm);

// A docroot whose every part is a link to this copy.
$linked = $root . '/linked';
$link($linked . '/administrator/components/com_alfa', $copy . '/administrator');
$link($linked . '/components/com_alfa', $copy . '/site');
$link($linked . '/media/com_alfa', $copy . '/media');
$link($linked . '/plugins/alfa-item-fields/choice', $copy . '/plugins/alfa-item-fields/choice');
$link($linked . '/modules/mod_one', $copy . '/modules/mod_one');
$link($linked . '/media/mod_one', $copy . '/modules/mod_one/media');
$link($linked . '/modules/mod_two', $copy . '/modules/mod_two');

/**
 * The check as a suite makes it, in a process of its own: the harness of a copy required, the check, then a line.
 *
 * @return array{exit: int, out: string, err: string}
 */
$run = static function (string $harnessFile, string $docroot, array $parts): array {
    $code = 'require ' . var_export($harnessFile, true) . '; ThisCopy::orRefuse(docroot: ' . var_export($docroot, true)
        . ', parts: ' . var_export($parts, true) . '); echo "ran after the check\n";';
    $process = proc_open([PHP_BINARY, '-n', '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

    if (!\is_resource($process)) {
        return ['exit' => -1, 'out' => '', 'err' => 'no process'];
    }

    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return ['exit' => proc_close($process), 'out' => $out, 'err' => $err];
};

$copyHarness = $copy . '/tests/harness/ThisCopy.php';

// [TC1]
echo "TC1 another install of the component\n";
$check('[TC1] the docroot\'s item field form is older than this copy\'s: no Values tab', [
    str_contains((string) file_get_contents($older . '/administrator/components/com_alfa/forms/itemfield.xml'), 'name="values"'),
    str_contains((string) file_get_contents($copy . '/administrator/forms/itemfield.xml'), 'name="values"'),
], [false, true]);
$check('[TC1] ★ refused: the process ends with 2 before the line after the check, with the one message naming the folder and this copy\'s to link it to', $run($copyHarness, $older, ['component']), [
    'exit' => 2,
    'out' => '',
    'err' => ThisCopy::message(differences: ['administrator/components/com_alfa' => $copy . '/administrator']),
]);
$check('[TC1] the message, as a suite\'s user reads it', ThisCopy::message(differences: ['administrator/components/com_alfa' => '/repo/administrator']),
    "The docroot runs another copy of what this suite reads: Joomla would read those files, not this copy's. Link each of these to this copy, or run the installed copy:\n"
    . "  administrator/components/com_alfa to /repo/administrator\n");

// [TC2]
echo "TC2 a docroot linked to this copy\n";
$every = ['component', 'site', 'media', 'plugin:alfa-item-fields/choice', 'module:mod_one', 'module:mod_two'];
$check('[TC2] ★ runs: the line after the check is reached, nothing is said', $run($copyHarness, $linked, $every), ['exit' => 0, 'out' => "ran after the check\n", 'err' => '']);
$check('[TC2] no folder differs', ThisCopy::differences(docroot: $linked, copy: $copy, parts: $every), []);

// [TC3]
echo "TC3 each part\n";
$check('[TC3] the older docroot: every part it lacks is named with this copy\'s folder; a module\'s media only when it has one', ThisCopy::differences(docroot: $older, copy: $copy, parts: $every), [
    'administrator/components/com_alfa' => $copy . '/administrator',
    'components/com_alfa' => $copy . '/site',
    'media/com_alfa' => $copy . '/media',
    'plugins/alfa-item-fields/choice' => $copy . '/plugins/alfa-item-fields/choice',
    'modules/mod_one' => $copy . '/modules/mod_one',
    'media/mod_one' => $copy . '/modules/mod_one/media',
    'modules/mod_two' => $copy . '/modules/mod_two',
]);

// The component linked, the plugin another install's: only the plugin is named.
$half = $root . '/half';
$link($half . '/administrator/components/com_alfa', $copy . '/administrator');
$write($half . '/plugins/alfa-item-fields/choice/params/value.xml', "<form/>\n");
// The module linked, its media another install's: only the media is named.
$link($half . '/modules/mod_one', $copy . '/modules/mod_one');
$write($half . '/media/mod_one/one.css', "\n");
$check('[TC3] a part linked and another not: only the other is named', ThisCopy::differences(docroot: $half, copy: $copy, parts: ['component', 'plugin:alfa-item-fields/choice', 'module:mod_one']), [
    'plugins/alfa-item-fields/choice' => $copy . '/plugins/alfa-item-fields/choice',
    'media/mod_one' => $copy . '/modules/mod_one/media',
]);
$check('[TC3] a suite naming only the linked part runs', $run($copyHarness, $half, ['component'])['exit'], 0);

// [TC4] An installed copy: the component the suite runs from, under its own docroot.
echo "TC4 an installed copy\n";
$shop = $root . '/shop';
$installed = $shop . '/administrator/components/com_alfa';
$write($installed . '/forms/itemfield.xml', $newForm);
$write($installed . '/tests/harness/ThisCopy.php', (string) file_get_contents($harness));
$write($shop . '/media/com_alfa/joomla.asset.json', "{}\n");
$write($shop . '/plugins/alfa-item-fields/choice/params/value.xml', "<form/>\n");
$installedParts = ['component', 'media', 'plugin:alfa-item-fields/choice'];
$check('[TC4] its own docroot runs', $run($installed . '/tests/harness/ThisCopy.php', $shop, $installedParts), ['exit' => 0, 'out' => "ran after the check\n", 'err' => '']);
$check('[TC4] another site\'s docroot is refused, naming every part with the installed copy\'s folder', $run($installed . '/tests/harness/ThisCopy.php', $older, $installedParts), [
    'exit' => 2,
    'out' => '',
    'err' => ThisCopy::message(differences: [
        'administrator/components/com_alfa' => $installed,
        'media/com_alfa' => $shop . '/media/com_alfa',
        'plugins/alfa-item-fields/choice' => $shop . '/plugins/alfa-item-fields/choice',
    ]),
]);

// [TC5]
echo "TC5 a part the check does not know\n";

try {
    ThisCopy::differences(docroot: $linked, copy: $copy, parts: ['template:atum']);
    $unknown = 'answered';
} catch (LogicException $error) {
    $unknown = $error->getMessage();
}

$check('[TC5] stops with the error that names the parts it knows', $unknown, 'ThisCopy knows no part "template:atum": component, site, media, plugin:<group>/<element> or module:<name>.');

// [TC6] The one check: every suite that reads the docroot's copy calls it; none keeps its own.
echo "TC6 the one check\n";
$callers = [];
$ownChecks = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tests, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = substr($file->getPathname(), \strlen($tests) + 1);

    if ($file->getExtension() !== 'php' || str_starts_with($path, 'harness/') || $path === 'setup/this-copy-suite.php') {
        continue;
    }

    $source = (string) file_get_contents($file->getPathname());

    if (str_contains($source, 'ThisCopy::orRefuse(')) {
        $callers[] = $path;
    }

    // A check of its own: a docroot's folder compared by its real path, or a refusal saying the docroot is not this copy.
    if (preg_match('/realpath\(\s*(?:\$docroot|JPATH_ROOT|JPATH_ADMINISTRATOR|JPATH_SITE)\b/', $source) === 1
        || preg_match('/STDERR,\s*"The docroot\'s [^"]*not this copy/', $source) === 1) {
        $ownChecks[] = $path;
    }
}

sort($callers);
$check('[TC6] ★ the ten suites that read the docroot\'s copy call the one check', $callers, [
    'admin/field-values-save-reach-suite.php',
    'admin/picker-states-suite.php',
    'admin/reach-suite.php',
    'admin/style-variables-suite.php',
    'item/field-new-value-suite.php',
    'item/product-sections-tab-suite.php',
    'listing/label-categories-suite.php',
    'modules/easy-articles-standalone-suite.php',
    'pricing/discount-trial-suite.php',
    'setup/package-own-extensions-suite.php',
]);
$check('[TC6] ★ no suite keeps a check of its own', $ownChecks, []);

echo "\nthis copy: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
