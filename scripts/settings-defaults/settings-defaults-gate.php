<?php

/**
 * Settings defaults gate: a setting a site does not hold behaves as the default the package's manifest or the
 * component's Options form gives it.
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
 * The component's own Options (administrator/config.xml) are judged the same way, wherever the package reads them:
 * ->get() or ->def() on getParams('com_alfa'), on a call of a function of the package that returns them (followed from
 * function to function), or on a variable of a function or a property of a class such a call is assigned to. The name
 * read is the one the code writes, or a constant of the class or of another class holding it. A read whose fallback is
 * ComponentOptions::defaults()[the same name] takes the form's default by construction. A read by a name the code
 * computes (a helper reading each name it is given) can only be right with that fallback.
 *
 *   SO0  the judge of the Options itself, on a form and code made for it
 *   SO1  every read of an Option by its name gives its default when the site holds none
 *   SO2  every read of an Option by a name the code computes takes ComponentOptions::defaults() of that name
 *   SO3  no Option with a default offers an option of an empty value
 *   SO4  every Option with a default is read: by its name, or its name is written in the package's PHP (handed to a
 *        read of SO2); each of these is listed as a note with where its name is written
 *
 * A read on a parameter a caller hands the Options is not followed (the gate cannot tell a module's own settings from
 * them there); the other reads of the same Option are.
 *
 * A list without a default is saved with its first option (the browser picks it), and is judged with that one; the
 * empty option of a required field is a prompt the form never saves. A subform's rows are read through each module's
 * own normaliser and are not judged here.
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
 * The settings of a manifest or of a form: name => the value a saved form holds (null where it holds none), the values
 * of its options and whether the form gives the default itself (a list without one is saved with its first option).
 *
 * @param string $path The fields, as an XPath from the root.
 *
 * @return array<string, array{default: ?string, options: list<string>, declared: bool}>
 */
function settings(SimpleXMLElement $manifest, string $path = 'config/fields[@name="params"]//fieldset/field[@name]'): array
{
    $out = [];

    foreach ($manifest->xpath($path) ?: [] as $field) {
        if (in_array((string) $field['type'], NO_VALUE, true)) {
            continue;
        }

        $options = [];

        foreach ($field->option as $option) {
            // The empty option of a required field is a prompt: the form never saves it.
            if ((string) $option['value'] !== '' || !in_array((string) $field['required'], ['true', '1'], true)) {
                $options[] = (string) $option['value'];
            }
        }

        $declared = isset($field['default']);
        $default = $declared ? (string) $field['default'] : null;

        if ($default === null && (string) $field['type'] === 'list' && !in_array((string) $field['multiple'], ['true', '1'], true) && $options !== []) {
            $default = $options[0];
        }

        $out[(string) $field['name']] = ['default' => $default, 'options' => $options, 'declared' => $declared];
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
 * same file or of a class of the package holding one), else its code.
 *
 * @param list<mixed> $part The fallback's tokens.
 * @param array<string, string> $constants The constants of the file, by name, as written.
 * @param array<string, array<string, string>> $classes The constants of the package's classes, by class short name.
 *
 * @return array{value: mixed}|array{code: string}
 */
function literal(array $part, array $constants, Closure $text, array $classes = []): array
{
    $code = implode('', array_map($text, $part));

    if (count($part) === 3 && is_array($part[1]) && $part[1][0] === T_DOUBLE_COLON) {
        $owner = in_array(strtolower($text($part[0])), ['self', 'static'], true) ? $constants : ($classes[shortName($text($part[0]))] ?? []);

        if (isset($owner[$text($part[2])])) {
            $tokens = array_values(array_filter(token_get_all('<?php ' . $owner[$text($part[2])] . ';'), static fn ($t): bool => !is_array($t) || !in_array($t[0], [T_OPEN_TAG, T_WHITESPACE], true)));

            return literal(array_slice($tokens, 0, -1), [], $text);
        }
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

/** A class name as the code writes it, without its namespace. */
function shortName(string $name): string
{
    return substr($name, (int) strrpos('\\' . $name, '\\'));
}

/**
 * A file's tokens without whitespace and comments.
 *
 * @return list<mixed>
 */
function tokens(string $code): array
{
    return array_values(array_filter(token_get_all($code), static fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
}

/** A token's text, a class name without its namespace. */
function word(mixed $token): string
{
    if (!is_array($token)) {
        return $token;
    }

    return in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) ? shortName($token[1]) : $token[1];
}

/**
 * The PHP of the component and of the extensions alfa.xml installs: path => code. The tests and the scripts are no part
 * of a shop.
 *
 * @return array<string, string>
 */
function packageCode(string $root): array
{
    $files = [];

    foreach (['administrator', 'site', 'api', 'modules', 'plugins', 'layouts'] as $folder) {
        if (!is_dir($root . '/' . $folder)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);

            if ($file->getExtension() === 'php' && preg_match('~(^|/)(tests|vendor|language)/~', $path) !== 1) {
                $files[$path] = (string) file_get_contents($file->getPathname());
            }
        }
    }

    if (is_file($root . '/script.php')) {
        $files['script.php'] = (string) file_get_contents($root . '/script.php');
    }

    return $files;
}

/** The short name of the first class, trait, interface or enum a file declares, '' for none. */
function className(array $tokens): string
{
    foreach ($tokens as $i => $t) {
        if (is_array($t) && in_array($t[0], [T_CLASS, T_TRAIT, T_INTERFACE, T_ENUM], true) && is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_STRING
            && !(is_array($tokens[$i - 1] ?? null) && in_array($tokens[$i - 1][0], [T_NEW, T_DOUBLE_COLON], true))) {
            return $tokens[$i + 1][1];
        }
    }

    return '';
}

/**
 * The constants of the package's classes, as written, by class short name. A constant two classes of one short name
 * write differently is left out: the gate cannot tell which one a read names.
 *
 * @param array<string, string> $files
 *
 * @return array<string, array<string, string>>
 */
function classConstants(array $files): array
{
    $out = [];
    $clash = [];

    foreach ($files as $code) {
        $class = className(tokens($code));

        if ($class === '' || preg_match_all('/\bconst\s+([A-Z_][A-Z0-9_]*)\s*=\s*([^;]+);/', $code, $m, PREG_SET_ORDER) === 0) {
            continue;
        }

        foreach ($m as [, $name, $value]) {
            $value = trim($value);

            if (isset($out[$class][$name]) && $out[$class][$name] !== $value) {
                $clash[$class][$name] = true;
            }

            $out[$class][$name] = $value;
        }
    }

    foreach ($clash as $class => $names) {
        $out[$class] = array_diff_key($out[$class], $names);
    }

    return $out;
}

/**
 * For each token, the named function it is in (its index in the tokens), -1 outside any: a closure is part of the
 * function it is written in, as its variables are.
 *
 * @param list<mixed> $tokens
 *
 * @return list<int>
 */
function scopes(array $tokens): array
{
    $out = [];
    $depth = 0;
    $stack = [];
    $pending = null;

    foreach ($tokens as $i => $t) {
        if (is_array($t) && $t[0] === T_FUNCTION) {
            $next = ($tokens[$i + 1] ?? null) === '&' ? $i + 2 : $i + 1;
            $pending = is_array($tokens[$next] ?? null) && $tokens[$next][0] === T_STRING && $stack === [] ? $i : $pending;
        }

        if ($t === ';') {
            // An abstract or interface method has no body.
            $pending = null;
        }

        if ($t === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $depth++;

            if ($pending !== null && $t === '{') {
                $stack[] = [$depth, $pending];
                $pending = null;
            }
        } elseif ($t === '}') {
            if ($stack !== [] && end($stack)[0] === $depth) {
                array_pop($stack);
            }

            $depth--;
        }

        $out[$i] = $stack === [] ? -1 : end($stack)[1];
    }

    return $out;
}

/**
 * The end of the argument list that opens at $open (a '('): the index of its ')'.
 *
 * @param list<mixed> $tokens
 */
function closing(array $tokens, int $open): int
{
    for ($depth = 0, $i = $open, $n = count($tokens); $i < $n; $i++) {
        $depth += in_array($tokens[$i], ['(', '['], true) ? 1 : (in_array($tokens[$i], [')', ']'], true) ? -1 : 0);

        if ($depth === 0) {
            return $i;
        }
    }

    return $n - 1;
}

/**
 * Whether the tokens ending at $end (a ')') are a call that gives com_alfa's Options: getParams('com_alfa'), or a
 * function of the package that hands them out ($sources).
 *
 * @param list<mixed> $tokens
 * @param array<string, list<string>> $sources Class short name => its functions that hand out the Options.
 */
function givesOptions(array $tokens, int $end, string $class, array $sources): bool
{
    if ($tokens[$end] !== ')') {
        return false;
    }

    for ($depth = 0, $open = $end; $open > 0; $open--) {
        $depth += $tokens[$open] === ')' ? 1 : ($tokens[$open] === '(' ? -1 : 0);

        if ($depth === 0) {
            break;
        }
    }

    $function = word($tokens[$open - 1] ?? '');

    if ($function === 'getParams' && $end === $open + 2 && is_array($tokens[$open + 1]) && trim($tokens[$open + 1][1], '\'"') === 'com_alfa') {
        return true;
    }

    $operator = $tokens[$open - 2] ?? null;
    $owner = word($tokens[$open - 3] ?? '');

    if (!is_array($operator) || !in_array($operator[0], [T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)) {
        return false;
    }

    $owner = in_array(strtolower($owner), ['self', 'static', '$this'], true) ? $class : $owner;

    return in_array($function, $sources[$owner] ?? [], true);
}

/**
 * The variable or property that ends at token $i: "<function> $x" for a variable of a named function (closures being
 * part of it), "this x" for $this->x, "static $x" for self::$x and static::$x; null for anything else.
 *
 * @param list<mixed> $tokens
 * @param list<int> $scopes
 */
function holderAt(array $tokens, array $scopes, int $i): ?string
{
    $t = $tokens[$i] ?? null;
    $arrow = static fn (mixed $token): bool => is_array($token) && in_array($token[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true);

    if (is_array($t) && $t[0] === T_VARIABLE && $t[1] !== '$this') {
        $before = $tokens[$i - 1] ?? null;

        if (is_array($before) && $before[0] === T_DOUBLE_COLON) {
            return in_array(strtolower(word($tokens[$i - 2] ?? '')), ['self', 'static'], true) ? 'static ' . $t[1] : null;
        }

        return $arrow($before) ? null : $scopes[$i] . ' ' . $t[1];
    }

    if (is_array($t) && $t[0] === T_STRING && $arrow($tokens[$i - 1] ?? null) && word($tokens[$i - 2] ?? '') === '$this') {
        return 'this ' . $t[1];
    }

    return null;
}

/**
 * Whether the expression from token $from to the first ';' or ',' outside brackets hands on com_alfa's Options: a call
 * that gives them, or a holder of them, not read there (no -> or [ after it).
 *
 * @param list<mixed> $tokens
 * @param list<int> $scopes
 * @param array<string, list<string>> $sources
 * @param array<string, true> $holders
 */
function handsOn(array $tokens, array $scopes, int $from, string $class, array $sources, array $holders): bool
{
    for ($j = $from, $depth = 0, $n = count($tokens); $j < $n; $j++) {
        if ($depth <= 0 && in_array($tokens[$j], [';', ','], true)) {
            return false;
        }

        $depth += in_array($tokens[$j], ['(', '['], true) ? 1 : (in_array($tokens[$j], [')', ']'], true) ? -1 : 0);
        $after = $tokens[$j + 1] ?? null;

        if ((is_array($after) && in_array($after[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)) || $after === '[') {
            continue;
        }

        if (givesOptions($tokens, $j, $class, $sources) || isset($holders[(string) holderAt($tokens, $scopes, $j)])) {
            return true;
        }
    }

    return false;
}

/**
 * The variables and properties of a file that hold com_alfa's Options: each assigned an expression that hands them on.
 *
 * @param list<mixed> $tokens
 * @param list<int> $scopes
 * @param array<string, list<string>> $sources
 *
 * @return array<string, true>
 */
function optionHolders(array $tokens, array $scopes, string $class, array $sources): array
{
    $holders = [];

    do {
        $found = false;

        foreach ($tokens as $i => $t) {
            if ($t !== '=' && !(is_array($t) && $t[0] === T_COALESCE_EQUAL)) {
                continue;
            }

            $name = holderAt($tokens, $scopes, $i - 1);

            if ($name !== null && !isset($holders[$name]) && handsOn($tokens, $scopes, $i + 1, $class, $sources, $holders)) {
                $holders[$name] = true;
                $found = true;
            }
        }
    } while ($found);

    return $holders;
}

/** Whether a file may hold a read of the Options: it calls getParams() or a function that hands them out. */
function mentionsOptions(string $code, array $sources): bool
{
    if (str_contains($code, 'getParams(')) {
        return true;
    }

    foreach ($sources as $functions) {
        foreach ($functions as $function) {
            if (str_contains($code, $function . '(')) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The functions of the package that hand out com_alfa's Options, by class short name: those that return
 * getParams('com_alfa'), a call of another such function, or a variable or property holding one.
 *
 * @param array<string, string> $files
 *
 * @return array<string, list<string>>
 */
function optionSources(array $files): array
{
    $sources = [];

    do {
        $found = false;

        foreach ($files as $code) {
            if (!mentionsOptions($code, $sources)) {
                continue;
            }

            $tokens = tokens($code);
            $class = className($tokens);
            $scopes = scopes($tokens);
            $holders = optionHolders($tokens, $scopes, $class, $sources);

            foreach ($tokens as $i => $t) {
                if (!is_array($t) || $t[0] !== T_RETURN || $scopes[$i] < 0 || !handsOn($tokens, $scopes, $i + 1, $class, $sources, $holders)) {
                    continue;
                }

                $start = $scopes[$i];
                $name = word($tokens[$start + 1] === '&' ? $tokens[$start + 2] : $tokens[$start + 1]);

                if (!in_array($name, $sources[$class] ?? [], true)) {
                    $sources[$class][] = $name;
                    $found = true;
                }
            }
        }
    } while ($found);

    return $sources;
}

/**
 * The reads of com_alfa's Options in one file: ->get() or ->def() on getParams('com_alfa'), on a call of a function
 * that hands them out, or on a variable or property holding them. Each with its name (['name' => string] where the
 * code writes it or names a constant holding it, ['computed' => code] else), its fallback and its place. A fallback
 * taken from the Options form, ComponentOptions::defaults()[the same name], is ['form' => true].
 *
 * @param array<string, list<string>> $sources
 * @param array<string, array<string, string>> $classes
 *
 * @return list<array{name: array, fallback: array, at: string}>
 */
function optionReads(string $code, string $file, array $sources, array $classes): array
{
    if (!mentionsOptions($code, $sources)) {
        return [];
    }

    $tokens = tokens($code);
    $class = className($tokens);
    $scopes = scopes($tokens);
    $own = $classes[$class] ?? [];
    $holders = optionHolders($tokens, $scopes, $class, $sources);
    $out = [];

    for ($i = 1, $n = count($tokens); $i < $n - 3; $i++) {
        if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)
            || !in_array(strtolower(word($tokens[$i + 1])), ['get', 'def'], true) || $tokens[$i + 2] !== '('
            || !(givesOptions($tokens, $i - 1, $class, $sources) || isset($holders[(string) holderAt($tokens, $scopes, $i - 1)]))) {
            continue;
        }

        $end = closing($tokens, $i + 2);
        $arguments = [[]];

        for ($j = $i + 3, $depth = 0; $j < $end; $j++) {
            if ($depth === 0 && $tokens[$j] === ',') {
                $arguments[] = [];

                continue;
            }

            $depth += in_array($tokens[$j], ['(', '['], true) ? 1 : (in_array($tokens[$j], [')', ']'], true) ? -1 : 0);
            $arguments[count($arguments) - 1][] = $tokens[$j];
        }

        $nameCode = implode('', array_map('word', $arguments[0]));
        $named = literal($arguments[0], $own, word(...), $classes);
        $name = isset($named['value']) && is_string($named['value']) ? ['name' => $named['value']] : ['computed' => $nameCode];
        $at = $file . ':' . $tokens[$i + 1][2];

        if (!isset($arguments[1]) || $arguments[1] === []) {
            $out[] = ['name' => $name, 'fallback' => ['none'], 'at' => $at];

            continue;
        }

        $fallbackCode = implode('', array_map('word', $arguments[1]));
        $form = 'ComponentOptions::defaults()[' . $nameCode . ']';
        $fallback = in_array($fallbackCode, [$form, $form . '??null', $form . "??''"], true) ? ['form' => true] : literal($arguments[1], $own, word(...), $classes);
        $out[] = ['name' => $name, 'fallback' => $fallback, 'at' => $at];
    }

    return $out;
}

/**
 * The findings for the component's Options: [reads by name unlike the default, reads by a computed name that do not
 * take the form's default, options of an empty value beside a default, Options with a default no read names, the
 * number of Options with a default].
 *
 * @param array<string, array{default: ?string, options: list<string>, declared: bool}> $settings
 * @param list<array{name: array, fallback: array, at: string}> $reads
 * @param array<string, string> $files The package's code, to say where a name no read names is written.
 *
 * @return array{0: list<string>, 1: list<string>, 2: list<string>, 3: list<string>, 4: int}
 */
function judgeOptions(array $settings, array $reads, array $files): array
{
    $unlike = [];
    $computed = [];
    $named = [];

    foreach ($reads as $read) {
        $fallback = $read['fallback'];

        if (isset($read['name']['computed'])) {
            if (!isset($fallback['form'])) {
                $computed[] = "an Option read by the name {$read['name']['computed']} at {$read['at']}: its fallback is "
                    . (isset($fallback['code']) ? $fallback['code'] : ($fallback === ['none'] ? 'none' : json_encode($fallback['value'])))
                    . ", where only the Options form's default, ComponentOptions::defaults()[{$read['name']['computed']}], is right for every name it reads";
            }

            continue;
        }

        $name = $read['name']['name'];
        $setting = $settings[$name] ?? null;

        if ($setting === null) {
            continue;
        }

        $named[$name] = true;
        $default = $setting['default'];

        if (isset($fallback['form'])) {
            if (!$setting['declared']) {
                $unlike[] = "{$name} at {$read['at']}: ComponentOptions::defaults() holds no default for it, the Options form gives it none";
            }

            continue;
        }

        if ($default === null || $default === '') {
            continue;
        }

        if (isset($fallback['code'])) {
            $unlike[] = "{$name} at {$read['at']}: the fallback {$fallback['code']} is not a value the gate can read; the default is \"{$default}\"";
        } elseif ($fallback === ['none']) {
            $unlike[] = "{$name} at {$read['at']}: no fallback, so a site without it reads null; the default is \"{$default}\"";
        } elseif (!same($fallback['value'], $default)) {
            $unlike[] = "{$name} at {$read['at']}: the fallback " . json_encode($fallback['value']) . " is not the default \"{$default}\"";
        }
    }

    $empty = [];
    $unnamed = [];
    $judged = 0;

    foreach ($settings as $name => $setting) {
        if ($setting['default'] === null || $setting['default'] === '') {
            continue;
        }

        $judged++;

        if (in_array('', $setting['options'], true)) {
            $empty[] = "{$name}: default \"{$setting['default']}\", and an option of an empty value";
        }

        if (!isset($named[$name])) {
            $places = [];

            foreach ($files as $path => $code) {
                if (preg_match('/[\'"]' . preg_quote($name, '/') . '[\'"]/', $code, $m, PREG_OFFSET_CAPTURE) === 1) {
                    $places[] = $path . ':' . (substr_count(substr($code, 0, $m[0][1]), "\n") + 1);
                }
            }

            $unnamed[] = "{$name} (default \"{$setting['default']}\"): " . ($places === [] ? 'its name is written in no PHP of the package' : 'named at ' . implode(', ', array_slice($places, 0, 3)));
        }
    }

    return [$unlike, $computed, $empty, $unnamed, $judged];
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

// SO0: the judge of the component's Options itself, on a form and code made for it.
echo "SO0 the judge of the Options itself\n";
$form = simplexml_load_string(<<<'XML'
<config><fieldset name="basic">
    <field name="limit" type="number" default="25"/>
    <field name="order" type="list" default="a.id DESC"><option value="a.id DESC">Newest</option><option value="name ASC">Name</option></field>
    <field name="shows" type="radio" default="1"><option value="1">Show</option><option value="0">Hide</option></field>
    <field name="look" type="subform" default='{"name":"New"}'/>
    <field name="colour" type="color" default=""/>
    <field name="mode" type="list"><option value="a">A</option><option value="b">B</option></field>
    <field name="place" type="list" default="top"><option value="">None</option><option value="top">Top</option></field>
    <field name="spare" type="number" default="3"/>
    <field name="money" type="list" default="978" required="true"><option value="">Select</option><option value="978">Euro</option></field>
    <field name="line" type="spacer" default="x"/>
</fieldset></config>
XML);
$fixtures = [
    'shop.php' => <<<'PHP'
<?php
namespace Fixture;

use Joomla\CMS\Component\ComponentHelper;

final class Shop
{
    public const LIMIT = 'limit';
    private const NONE = 0;
    private $options;

    public static function options()
    {
        return ComponentHelper::getParams('com_alfa');
    }

    public function __construct()
    {
        $this->options = ComponentHelper::getParams('com_alfa');
    }

    public function read($params, string $name): void
    {
        ComponentHelper::getParams('com_alfa')->get('limit', 25);
        ComponentHelper::getParams('com_alfa')->get(self::LIMIT, self::NONE);
        $this->options->get('shows', true);
        $o = self::options();
        $o->get('order');
        $o->get('look', ComponentOptions::defaults()['look']);
        $o->get('mode', \Alfa\Fixture\ComponentOptions::defaults()['mode']);
        $o->get($name, ComponentOptions::defaults()[$name] ?? null);
        $o->get($name, 1);
        $params->get('limit', 0);
        $on = static fn (string $key): bool => (bool) $o->get($key);
        ComponentHelper::getParams('com_alfa')->get('colour', 'red');
        ComponentHelper::getParams('com_alfa')->get('money', 978);
        ComponentHelper::getParams('com_media')->get('limit', 0);
    }

    public function other(): void
    {
        $o->get('limit', 0);
    }
}
PHP,
    'use.php' => <<<'PHP'
<?php
\Fixture\Shop::options()->get('order', 'a.id DESC');
$x = \Fixture\Shop::options();
$x->get('place', 'top');
$x->get(\Fixture\Shop::LIMIT, 30);
PHP,
];
$at = static fn (string $needle): string => 'shop.php:' . (substr_count(substr($fixtures['shop.php'], 0, (int) strpos($fixtures['shop.php'], $needle)), "\n") + 1);
$fixtureClasses = classConstants($fixtures);
$fixtureSources = optionSources($fixtures);
$fixtureReads = [];

foreach ($fixtures as $path => $code) {
    $fixtureReads = [...$fixtureReads, ...optionReads($code, $path, $fixtureSources, $fixtureClasses)];
}

[$unlike, $computed, $empty, $unnamed, $judged] = judgeOptions(settings($form, 'fieldset/field[@name]'), $fixtureReads, $fixtures);
$check('[SO0] the functions that hand out the Options are found: one returning getParams(\'com_alfa\'), not one reading a setting of it', $fixtureSources, ['Shop' => ['options']]);
$check('[SO0] on the Options themselves, a function handing them out (of another file too), a property and a variable holding them: a fallback unlike the default (through a constant of the class or of another), a read without one and the form\'s default of an Option the form gives none are found; a module\'s own settings, another component\'s Options and a variable of another function are not read', $unlike, [
    'limit at ' . $at('self::LIMIT') . ': the fallback 0 is not the default "25"',
    'order at ' . $at("get('order')") . ': no fallback, so a site without it reads null; the default is "a.id DESC"',
    'mode at ' . $at("['mode']") . ': ComponentOptions::defaults() holds no default for it, the Options form gives it none',
    'limit at use.php:5: the fallback 30 is not the default "25"',
]);
$check('[SO0] a read by a name the code computes passes only with the form\'s default of that name (in a closure too)', $computed, [
    'an Option read by the name $name at ' . $at('$o->get($name, 1)') . ': its fallback is 1, where only the Options form\'s default, ComponentOptions::defaults()[$name], is right for every name it reads',
    'an Option read by the name $key at ' . $at('$o->get($key)') . ': its fallback is none, where only the Options form\'s default, ComponentOptions::defaults()[$key], is right for every name it reads',
]);
$check('[SO0] an option of an empty value beside a default is found, not the prompt of a required field; an Option no read names is listed, a spacer is no setting', [$empty, $unnamed, $judged], [
    ['place: default "top", and an option of an empty value'],
    ['spare (default "3"): its name is written in no PHP of the package'],
    8,
]);

// SO1 to SO4: the component's Options.
$files = packageCode($root);
$classes = classConstants($files);
$sources = optionSources($files);
$optionReads = [];

foreach ($files as $path => $code) {
    if (str_contains($code, '->get(') || str_contains($code, '->def(')) {
        $optionReads = [...$optionReads, ...optionReads($code, $path, $sources, $classes)];
    }
}

$options = settings(simplexml_load_file($root . '/administrator/config.xml'), '//fieldset/field[@name]');
[$unlike, $computed, $empty, $unnamed, $judged] = judgeOptions($options, $optionReads, $files);
$nowhere = array_values(array_filter($unnamed, static fn (string $line): bool => str_ends_with($line, 'written in no PHP of the package')));
echo "SO1 to SO4 the component's Options: " . count($options) . " settings, {$judged} with a default, " . count($optionReads) . " reads\n";
$check('[SO1] every read of an Option by its name gives its default when the site holds none', $unlike, []);
$check('[SO2] every read of an Option by a name the code computes takes the Options form\'s default of that name', $computed, []);
$check('[SO3] no Option with a default offers an option of an empty value', $empty, []);
$check('[SO4] every Option with a default is read: by its name (SO1), or its name is handed to a read of SO2', $nowhere, []);
$check('[SO4] the Options form and the reads of it are found', $judged > 0 && count($optionReads) > 0, true);

foreach (array_diff($unnamed, $nowhere) as $line) {
    echo "  note [SO4] read by a name the code computes (SO2 judges the read): {$line}\n";
}

echo "\nsettings defaults: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
