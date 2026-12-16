<?php

/**
 * EVERY PHP FILE AND EVERY MANIFEST OF THE PACKAGE STATES OUR AUTHOR, COPYRIGHT AND LICENCE.
 *
 * Joomla shows a manifest's author, e-mail and address in its extensions list, and a file's header says whose code it
 * is and under which licence. Both are the same lines everywhere; whoever wrote an extension is named in its manifest
 * by a contributor element, right under the author.
 *
 *   [OD1] ★ every PHP file of the package has our author, copyright and license lines in its first docblock: the
 *         component's, each module's and plugin's the component's manifest lists, and in the repository the tests',
 *         the scripts' and the build's too.
 *   [OD2] ★ every manifest, the component's and each module's and plugin's, gives our author, e-mail, address,
 *         copyright and licence, once each.
 *   [OD3] ★ a file without a header, one whose licence or year differs, one with the lines in a later docblock, and a
 *         manifest with an element missing, another or twice are found.
 *
 * The libraries the package brings along are others' work and keep their own authors and licences: they are not
 * judged. Reads files only: nothing is written.
 *
 *   php tests/setup/own-details-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/own-details-suite.php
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

if (!is_file($docroot . '/includes/defines.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot);
require_once $docroot . '/includes/defines.php';
require_once \dirname(__DIR__) . '/harness/InstallCompare.php';

/** The lines of a file's header. */
const HEADER = [
    'author'    => 'Agamemnon Fakas <info@easylogic.gr>',
    'copyright' => '(C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.',
    'license'   => 'GNU General Public License version 3 or later; see LICENSE',
];

/** The elements of a manifest. */
const MANIFEST = [
    'author'      => 'Agamemnon Fakas',
    'authorEmail' => 'info@easylogic.gr',
    'authorUrl'   => 'https://easylogic.gr',
    'copyright'   => HEADER['copyright'],
    'license'     => HEADER['license'],
];

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

/** The header lines a PHP source does not have in its first docblock. */
$headerLacks = static function (string $source): array {
    $docblock = '';

    foreach (token_get_all($source) as $token) {
        if (\is_array($token) && $token[0] === T_DOC_COMMENT) {
            $docblock = $token[1];

            break;
        }
    }

    return array_keys(array_filter(
        HEADER,
        static fn (string $words, string $tag): bool => preg_match('/^\s*\* @' . $tag . ' +' . preg_quote($words, '/') . '$/m', $docblock) !== 1,
        ARRAY_FILTER_USE_BOTH,
    ));
};

/** The elements a manifest does not give once, in our words. */
$manifestLacks = static fn (SimpleXMLElement $manifest): array => array_keys(array_filter(
    MANIFEST,
    static fn (string $words, string $tag): bool => \count($manifest->{$tag}) !== 1 || (string) $manifest->{$tag} !== $words,
    ARRAY_FILTER_USE_BOTH,
));

echo "Every file and manifest of the package states our details\n" . str_repeat('=', 70) . "\n";

$repository = \dirname(__DIR__, 2);
$inRepository = is_file($repository . '/administrator/forms/item.xml');
$root = $inRepository ? $repository : $docroot;

try {
    $own = InstallCompare::ownExtensions(root: $root, repository: $inRepository);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}

// In the repository the module and plugin folders are walked whole, so one not yet in the component's manifest is
// judged too; a site holds other people's there, and only the package's own are.
$folders = $inRepository
    ? ['.github', 'administrator', 'api', 'build', 'modules', 'plugins', 'scripts', 'site', 'tests']
    : ['administrator/components/com_alfa', 'api/components/com_alfa', 'components/com_alfa', ...array_map(static fn (array $extension): string => substr($extension['folder'], \strlen($root) + 1), $own)];
$php = $inRepository ? array_map(static fn (string $path): string => substr($path, \strlen($root) + 1), [...glob($root . '/*.php'), $root . '/.php-cs-fixer.php']) : [];
$manifests = [];
$without = [];

if ($inRepository) {
    $manifests['alfa.xml'] = simplexml_load_file($root . '/alfa.xml');
}

foreach ($folders as $folder) {
    $count = \count($php);

    if (is_dir($root . '/' . $folder)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), \strlen($root) + 1);

            if ($file->getExtension() === 'php') {
                $php[] = $path;
            } elseif ($file->getExtension() === 'xml' && ($xml = @simplexml_load_file($file->getPathname())) && $xml->getName() === 'extension') {
                $manifests[$path] = $xml;
            }
        }
    }

    if (\count($php) === $count) {
        $without[] = $folder;
    }
}

// OD1 the files.
echo "OD1 the PHP files\n";
$check('[OD1] each folder of the package is read, and PHP is in it (' . \count($php) . ' files)', $without, []);
$lacking = array_filter(array_combine($php, array_map(static fn (string $path): array => $headerLacks((string) file_get_contents($root . '/' . $path)), $php)));
ksort($lacking);
$check('[OD1] ★ every one has our author, copyright and license lines in its first docblock', $lacking, []);

// OD2 the manifests.
echo "OD2 the manifests\n";
$listed = array_map(static fn (array $extension): string => substr($extension['folder'], \strlen($root) + 1), $own);
$check('[OD2] the component\'s manifest is read, and one in the folder of each module and plugin it lists (' . \count($manifests) . ' manifests)', [
    isset($manifests[$inRepository ? 'alfa.xml' : 'administrator/components/com_alfa/alfa.xml']),
    array_values(array_diff($listed, array_map(dirname(...), array_keys($manifests)))),
], [true, []]);
$lacking = array_filter(array_map($manifestLacks, $manifests));
ksort($lacking);
$check('[OD2] ★ every one gives our author, e-mail, address, copyright and licence, once each', $lacking, []);

// OD3 what the two readers find.
echo "OD3 a file or a manifest that differs\n";
$header = "/**\n" . implode('', array_map(static fn (string $tag, string $words): string => ' * @' . $tag . '  ' . $words . "\n", array_keys(HEADER), HEADER)) . ' */';
$elements = implode('', array_map(static fn (string $tag, string $words): string => '<' . $tag . '>' . $words . '</' . $tag . '>', array_keys(MANIFEST), MANIFEST));
$check('[OD3] ★ a file\'s header: as it must be, none, another licence, another year, in a later docblock', array_map($headerLacks, [
    "<?php\n\n" . $header . "\n\necho 1;\n",
    "<?php\n\necho 1;\n",
    "<?php\n\n" . str_replace('version 3 or later', 'version 2 or later', $header) . "\n",
    "<?php\n\n" . str_replace('2024-2026', '2026', $header) . "\n",
    "<?php\n\n/** What the file is. */\n\n" . $header . "\n",
]), [[], ['author', 'copyright', 'license'], ['license'], ['copyright'], ['author', 'copyright', 'license']]);
$check('[OD3] ★ a manifest: as it must be, its writer named beside the author, no address, another author, two licences', array_map(static fn (string $inside): array => $manifestLacks(new SimpleXMLElement('<extension>' . $inside . '</extension>')), [
    $elements,
    str_replace('</author>', '</author><contributor>Somebody Else</contributor>', $elements),
    str_replace('<authorUrl>https://easylogic.gr</authorUrl>', '', $elements),
    str_replace('<author>Agamemnon Fakas<', '<author>Somebody Else<', $elements),
    $elements . '<license>GNU General Public License version 2</license>',
]), [[], [], ['authorUrl'], ['author'], ['license']]);

echo "\nour details: {$pass} passed, {$fail} failed\n";

exit($fail > 0 ? 1 : 0);
