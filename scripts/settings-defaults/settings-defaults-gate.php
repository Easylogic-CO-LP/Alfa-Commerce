<?php

/**
 * Settings defaults gate: a setting a site does not hold behaves as the default the package's manifest gives it.
 *
 * Joomla writes a module's or a plugin's settings only where a person saves its form. The copy of a module the
 * installer makes holds none, an update adds none to the module and plugin copies saved before, and a module or plugin
 * saved before a release added a setting lacks it until it is saved again. Such a site reads the code's fallback where
 * a site whose form was saved reads the manifest's default. Joomla's Registry reads an empty value as absent, so a
 * setting whose default is empty, or an option of an empty value (Use Global, the storefront's own), behaves alike on
 * every site, whatever the fallback. A setting with a default behaves alike only where every read of it gives that
 * default when the site holds none. Nothing is stored to make them alike: the code reads the manifest's default.
 *
 * For each module and plugin alfa.xml installs, the settings of its manifest (the fields of its config, a subform's
 * rows aside) and every read of them in its own folder: $params->get('name', fallback) or ->def(), on any object whose
 * name ends in "params" ($params, $this->params, $data['params']).
 *
 *   SF0  the judge itself: a fallback unlike the default, a read without one, a default nothing reads, Joomla's own
 *        fallback unlike the default, and an option of an empty value beside a default are each found; an empty
 *        default with any fallback, and a default Joomla reads with the same fallback, pass
 *   SF1  every read of a setting with a default gives that default when the site holds none (a number compared as a
 *        number, true and false as 1 and 0)
 *   SF2  every setting with a default is read with it, by the extension or by Joomla (JOOMLA_READS)
 *   SF3  no setting with a default offers an option of an empty value: that option would read as the default, never
 *        as what it names
 *
 * A list without a default is saved with its first option (the browser picks it), and is judged with that one. A
 * subform's rows are read through each module's own normaliser and are not judged here.
 *
 * Reads files only: no Joomla, no database, no write.
 *
 *   php scripts/settings-defaults/settings-defaults-gate.php
 *
 * Exit code 0 when every arm passes.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/**
 * The module settings Joomla reads itself, with what it reads where a module holds none: Document\Renderer\Html\
 * ModuleRenderer reads cache and cachemode, ModuleHelper::moduleCache() reads owncache (any value but 0 caches) and
 * cache_time (the site's own cache time: no fixed value, so a module that declares one gives it itself), and
 * AbstractModuleDispatcher reads layout.
 */
const JOOMLA_READS = [
    'cache' => '0',
    'cachemode' => 'static',
    'owncache' => '1',
    'cache_time' => null,
    'layout' => 'default',
];

/** The field types that store nothing. */
const NO_VALUE = ['spacer', 'note'];

$root = dirname(__DIR__, 2);

/**
 * The settings of a manifest: name => the value a saved form holds (null where it holds none) and the values of its
 * options.
 *
 * @return array<string, array{default: ?string, options: list<string>}>
 */
function settings(SimpleXMLElement $manifest): array
{
    $out = [];

    foreach ($manifest->xpath('config/fields[@name="params"]//fieldset/field[@name]') ?: [] as $field) {
        if (in_array((string) $field['type'], NO_VALUE, true)) {
            continue;
        }

        $options = [];

        foreach ($field->option as $option) {
            $options[] = (string) $option['value'];
        }

        $default = isset($field['default']) ? (string) $field['default'] : null;

        if ($default === null && (string) $field['type'] === 'list' && !in_array((string) $field['multiple'], ['true', '1'], true) && $options !== []) {
            $default = $options[0];
        }

        $out[(string) $field['name']] = ['default' => $default, 'options' => $options];
    }

    return $out;
}

/**
 * The reads of settings in PHP code: each with its name, its fallback (['value' => mixed] for a literal, ['none'] for
 * no fallback, ['code' => string] for an expression) and its place.
 *
 * @return list<array{name: string, fallback: array, at: string}>
 */
function reads(string $code, string $file): array
{
    $tokens = array_values(array_filter(token_get_all($code), static fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $text = static fn ($t): string => is_array($t) ? $t[1] : $t;
    $constants = [];

    if (preg_match_all("/const\\s+([A-Z_][A-Z0-9_]*)\\s*=\\s*([^;]+);/", $code, $m, PREG_SET_ORDER) > 0) {
        foreach ($m as $match) {
            $constants[$match[1]] = trim($match[2]);
        }
    }

    $out = [];

    for ($i = 1, $n = count($tokens); $i < $n - 3; $i++) {
        if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)
            || !in_array(strtolower($text($tokens[$i + 1])), ['get', 'def'], true) || $tokens[$i + 2] !== '('
            || !is_array($tokens[$i + 3]) || $tokens[$i + 3][0] !== T_CONSTANT_ENCAPSED_STRING) {
            continue;
        }

        // The object read: a variable or property named ...params, or $x['params'].
        $before = $tokens[$i - 1];
        $receiver = $text($before);

        if ($before === ']' && $i >= 3) {
            $receiver = $text($tokens[$i - 2]);
        }

        if (preg_match('/params$/i', trim($receiver, '\'"')) !== 1) {
            continue;
        }

        $name = substr($tokens[$i + 3][1], 1, -1);
        $at = $file . ':' . $tokens[$i + 3][2];
        $j = $i + 4;

        if ($tokens[$j] === ')') {
            $out[] = ['name' => $name, 'fallback' => ['none'], 'at' => $at];

            continue;
        }

        if ($tokens[$j] !== ',') {
            continue;
        }

        $depth = 0;
        $part = [];

        for ($j++; $j < $n; $j++) {
            $t = $tokens[$j];

            if ($depth === 0 && ($t === ')' || $t === ',')) {
                break;
            }

            $depth += in_array($t, ['(', '['], true) ? 1 : (in_array($t, [')', ']'], true) ? -1 : 0);
            $part[] = $t;
        }

        $out[] = ['name' => $name, 'fallback' => literal($part, $constants, $text), 'at' => $at];
    }

    return $out;
}

/**
 * A fallback's value where it is a literal (a string, a number, true, false, null, an empty array, or a constant of the
 * same file holding one), else its code.
 *
 * @param list<mixed> $part The fallback's tokens.
 * @param array<string, string> $constants The constants of the file, by name, as written.
 *
 * @return array{value: mixed}|array{code: string}
 */
function literal(array $part, array $constants, Closure $text): array
{
    $code = implode('', array_map($text, $part));

    if (count($part) === 3 && in_array(strtolower($text($part[0])), ['self', 'static'], true) && is_array($part[1]) && $part[1][0] === T_DOUBLE_COLON && isset($constants[$text($part[2])])) {
        $tokens = array_values(array_filter(token_get_all('<?php ' . $constants[$text($part[2])] . ';'), static fn ($t): bool => !is_array($t) || !in_array($t[0], [T_OPEN_TAG, T_WHITESPACE], true)));

        return literal(array_slice($tokens, 0, -1), [], $text);
    }

    if (count($part) === 1 && is_array($part[0])) {
        [$id, $value] = $part[0];

        return match (true) {
            $id === T_CONSTANT_ENCAPSED_STRING && $value[0] === "'" => ['value' => strtr(substr($value, 1, -1), ["\\'" => "'", '\\\\' => '\\'])],
            $id === T_CONSTANT_ENCAPSED_STRING && !str_contains($value, '\\') => ['value' => substr($value, 1, -1)],
            $id === T_LNUMBER => ['value' => (int) $value],
            $id === T_DNUMBER => ['value' => (float) $value],
            $id === T_STRING && in_array(strtolower($value), ['true', 'false', 'null'], true) => ['value' => ['true' => true, 'false' => false, 'null' => null][strtolower($value)]],
            default => ['code' => $code],
        };
    }

    if (count($part) === 2 && $part[0] === '-' && is_array($part[1]) && in_array($part[1][0], [T_LNUMBER, T_DNUMBER], true)) {
        return ['value' => -(0 + $part[1][1])];
    }

    if ($code === '[]' || strtolower($code) === 'array()') {
        return ['value' => []];
    }

    return ['code' => $code];
}

/** Whether a fallback gives the default: as numbers where both are, true and false as 1 and 0, else as strings. */
function same(mixed $fallback, string $default): bool
{
    if (is_bool($fallback)) {
        $fallback = $fallback ? '1' : '0';
    }

    if (is_int($fallback) || is_float($fallback) || is_string($fallback)) {
        $fallback = (string) $fallback;

        return is_numeric($fallback) && is_numeric($default) ? (float) $fallback === (float) $default : $fallback === $default;
    }

    return false;
}

/**
 * The findings for one extension: [SF1, SF2, SF3] each a list of lines.
 *
 * @param array<string, array{default: ?string, options: list<string>}> $settings
 * @param list<array{name: string, fallback: array, at: string}> $reads
 *
 * @return array{0: list<string>, 1: list<string>, 2: list<string>, 3: int}
 */
function judge(string $extension, array $settings, array $reads, bool $module): array
{
    $byName = [];

    foreach ($reads as $read) {
        $byName[$read['name']][] = $read;
    }

    $unlike = [];
    $unread = [];
    $empty = [];
    $judged = 0;

    foreach ($settings as $name => $setting) {
        $default = $setting['default'];

        if ($default === null || $default === '') {
            continue;
        }

        $judged++;

        if (in_array('', $setting['options'], true)) {
            $empty[] = "{$extension} {$name}: default \"{$default}\", and an option of an empty value";
        }

        foreach ($byName[$name] ?? [] as $read) {
            $fallback = $read['fallback'];

            if (isset($fallback['code'])) {
                $unlike[] = "{$extension} {$name} at {$read['at']}: the fallback {$fallback['code']} is not a value the gate can read; the default is \"{$default}\"";
            } elseif ($fallback === ['none']) {
                $unlike[] = "{$extension} {$name} at {$read['at']}: no fallback, so a site without it reads null; the default is \"{$default}\"";
            } elseif (!same($fallback['value'], $default)) {
                $unlike[] = "{$extension} {$name} at {$read['at']}: the fallback " . json_encode($fallback['value']) . " is not the default \"{$default}\"";
            }
        }

        if (!isset($byName[$name])) {
            if ($module && array_key_exists($name, JOOMLA_READS)) {
                $joomla = JOOMLA_READS[$name];

                if ($joomla === null || !same($joomla, $default)) {
                    $unread[] = "{$extension} {$name}: Joomla reads it with " . ($joomla === null ? 'the site\'s own value' : "\"{$joomla}\"") . " where a module holds none, and nothing of the module gives the default \"{$default}\"";
                }
            } else {
                $unread[] = "{$extension} {$name}: default \"{$default}\", and nothing reads it with that fallback";
            }
        }
    }

    return [$unlike, $unread, $empty, $judged];
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n";

    foreach (is_array($got) ? $got : [json_encode($got)] as $line) {
        echo '         ' . (is_string($line) ? $line : json_encode($line)) . "\n";
    }
};

echo "Settings defaults: a setting a site does not hold behaves as its default\n" . str_repeat('=', 70) . "\n";

// SF0: the judge itself, on a manifest and code made for it.
echo "SF0 the judge itself\n";
$fixture = simplexml_load_string(<<<'XML'
<extension><config><fields name="params"><fieldset name="basic">
    <field name="speed" type="number" default="800"/>
    <field name="mode" type="radio" default="1"><option value="1">On</option><option value="0">Off</option></field>
    <field name="hidden" type="radio" default="0"><option value="1">On</option><option value="0">Off</option></field>
    <field name="colour" type="color" default=""/>
    <field name="shape" type="list"><option value="round">Round</option><option value="square">Square</option></field>
    <field name="place" type="list" default="top"><option value="">Use the storefront's</option><option value="top">Top</option></field>
    <field name="owncache" type="list" default="1"><option value="1">Use Global</option><option value="0">No</option></field>
    <field name="cache_time" type="number" default="900"/>
    <field name="label" type="spacer" default="x"/>
</fieldset></fields></config></extension>
XML);
$code = <<<'PHP'
<?php
class Fixture
{
    private const SPEED = 800;

    public function read($params, $data): void
    {
        $params->get('speed', self::SPEED);
        $data['params']->get('speed', 800.0);
        $params->get('mode', true);
        $params->get('mode', '0');
        $this->params->get('hidden');
        $params->get('colour', 'red');
        $params->get('shape', 'square');
        $params->get('place', 'top');
        $input->get('speed', 1);
    }
}
PHP;
[$unlike, $unread, $empty, $judged] = judge('fixture', settings($fixture), reads($code, 'fixture.php'), true);
$check('[SF0] a fallback unlike the default, a read without one, and the first option of a list without a default are found; a constant, a float and true pass; another object is not read', $unlike, [
    'fixture mode at fixture.php:11: the fallback "0" is not the default "1"',
    'fixture hidden at fixture.php:12: no fallback, so a site without it reads null; the default is "0"',
    'fixture shape at fixture.php:14: the fallback "square" is not the default "round"',
]);
$check('[SF0] Joomla\'s own fallback unlike the default is found (cache_time), the same one passes (owncache), a spacer is no setting', $unread, [
    'fixture cache_time: Joomla reads it with the site\'s own value where a module holds none, and nothing of the module gives the default "900"',
]);
$check('[SF0] an option of an empty value beside a default is found; an empty default with any fallback passes', [$empty, $judged], [['fixture place: default "top", and an option of an empty value'], 7]);
[, $plugin] = judge('fixture', ['owncache' => ['default' => '1', 'options' => []]], [], false);
$check('[SF0] a plugin\'s setting is never one Joomla reads for it', $plugin, ['fixture owncache: default "1", and nothing reads it with that fallback']);

// SF1 to SF3: the package.
$package = simplexml_load_file($root . '/alfa.xml');
$extensions = [];

foreach ($package->modules->module ?? [] as $module) {
    $element = (string) $module['module'];
    $extensions[$element] = ['folder' => 'modules/' . $element, 'manifest' => 'modules/' . $element . '/' . $element . '.xml', 'module' => true];
}

foreach ($package->plugins->plugin ?? [] as $plugin) {
    $folder = 'plugins/' . $plugin['group'] . '/' . $plugin['plugin'];
    $extensions['plg_' . $plugin['group'] . '_' . $plugin['plugin']] = ['folder' => $folder, 'manifest' => $folder . '/' . $plugin['plugin'] . '.xml', 'module' => false];
}

$all = [[], [], []];
$counted = 0;
$declared = 0;

foreach ($extensions as $extension => $where) {
    $manifest = is_file($root . '/' . $where['manifest']) ? simplexml_load_file($root . '/' . $where['manifest']) : false;

    if ($manifest === false) {
        $all[1][] = "{$extension}: its manifest {$where['manifest']} is not readable";

        continue;
    }

    $reads = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $where['folder'], FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() === 'php') {
            $reads = [...$reads, ...reads((string) file_get_contents($file->getPathname()), substr($file->getPathname(), strlen($root) + 1))];
        }
    }

    $settings = settings($manifest);
    $declared += count($settings);
    [$unlike, $unread, $empty, $judged] = judge($extension, $settings, $reads, $where['module']);
    $counted += $judged;
    $all = [[...$all[0], ...$unlike], [...$all[1], ...$unread], [...$all[2], ...$empty]];
}

echo "SF1 to SF3 the package: " . count($extensions) . " extensions, {$declared} settings, {$counted} with a default\n";
$check('[SF1] every read of a setting with a default gives that default when the site holds none', $all[0], []);
$check('[SF2] every setting with a default is read with it, by the extension or by Joomla', $all[1], []);
$check('[SF3] no setting with a default offers an option of an empty value', $all[2], []);
$check('[SF1] the package\'s manifests are read: settings with a default are judged', $counted > 0, true);

echo "\nsettings defaults: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
