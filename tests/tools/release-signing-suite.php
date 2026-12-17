<?php

/**
 * A RELEASE'S CHECKSUMS ARE MADE AND SIGNED BY ONE SCRIPT, WITH THE HASHING AND THE CHECKS THE SITE USES.
 *
 * Tools > Security fetches checksums-<version>.json and its .sig and checks them; build/integrity/sign.php makes both
 * from the installable zip with PackageHelper::hashInstallable() and a signer's ed25519 key, and checks what it wrote
 * with IntegrityHelper's own checks before it ends.
 *
 *   [RS1] ★ a key pair of the run's own (its public half given as the trusted one, as a bundled key would be) signs
 *         the package made from this repository: the list is PackageHelper::hashInstallable()'s, every file under the
 *         path it installs to, with its hash method; IntegrityHelper::signatureVerifies() accepts the exact bytes
 *         with that public key, and refuses them with the bundled keys and with one byte changed.
 *   [RS2] ★ the package laid out as it installs, judged by IntegrityHelper::verdictFromCatalog() against the signed
 *         list: official; a changed file reads modified, an added file in a folder of the package injected, a removed
 *         one missing; a change of whitespace alone changes nothing.
 *   [RS3] ★ the command line refuses a key that is neither bundled key: it ends 1, names the key's public half,
 *         writes nothing and never prints the private key; a version other than the package's is refused too, and a
 *         wrong call ends 2.
 *   [RS4] the hashing and the signature check are one each: PackageHelper's docblock names the script, the Security
 *         tab's check and the script call the same IntegrityHelper::signatureVerifies().
 *
 * Native PHP (zip and sodium). The package is zipped from this repository into a folder of the run's own, with the key
 * pair; both are removed after. Run from the repository (the script is not part of the installed component).
 *
 *   php tests/tools/release-signing-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Alfa\Build\Integrity\ReleaseSigner;
use Alfa\Component\Alfa\Administrator\Helper\IntegrityHelper;
use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;

$repository = dirname(__DIR__, 2);
$script = $repository . '/build/integrity/sign.php';

if (!is_file($repository . '/alfa.xml') || !is_dir($repository . '/administrator/src')) {
    echo "skipped: environment, the signing script is in the repository only: not measured [RS1] to [RS4]\n";
    exit(2);
}

if (!is_file($script)) {
    echo "  FAIL  [RS1] the repository has no build/integrity/sign.php\n\nrelease signing: 0 passed, 1 failed\n";
    exit(1);
}

if (!function_exists('sodium_crypto_sign_detached') || !class_exists(ZipArchive::class)) {
    echo "skipped: environment, PHP's sodium and zip extensions are needed: not measured [RS1] to [RS4]\n";
    exit(2);
}

require_once $script;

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
$try = static function (callable $read): mixed {
    try {
        return $read();
    } catch (Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage();
    }
};
// A folder of the run's own and everything in it, removed.
$remove = static function (string $folder): void {
    if (!is_dir($folder)) {
        return;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }

    @rmdir($folder);
};

echo "A release's checksums, made and signed by one script\n" . str_repeat('=', 70) . "\n";

$run = sys_get_temp_dir() . '/alfa-release-signing-' . bin2hex(random_bytes(4));
mkdir($run . '/out', 0o755, true);

try {
    // The installable package, zipped from this repository as a release zips it: alfa.xml at its root.
    $zip = $run . '/com_alfa.zip';
    $archive = new ZipArchive();
    $archive->open($zip, ZipArchive::CREATE);

    foreach (['alfa.xml', 'script.php'] as $file) {
        $archive->addFile($repository . '/' . $file, $file);
    }

    foreach (['administrator', 'site', 'api', 'media', 'modules', 'plugins', 'libraries'] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repository . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $archive->addFile($file->getPathname(), substr($file->getPathname(), strlen($repository) + 1));
        }
    }

    $archive->close();
    $version = trim((string) simplexml_load_file($repository . '/alfa.xml')->version);

    // A key pair of the run's own, its private half in a file outside the repository, as the owner keeps his.
    $pair = sodium_crypto_sign_keypair();
    $keyText = base64_encode(sodium_crypto_sign_secretkey($pair));
    $publicKey = base64_encode(sodium_crypto_sign_publickey($pair));
    file_put_contents($run . '/signer.key', $keyText);

    echo "\nRS1 signed with a key of the run's own\n";
    $written = $try(static fn (): array => ReleaseSigner::sign(zip: $zip, version: $version, keyFile: $run . '/signer.key', outFolder: $run . '/out', trustedKeys: [$publicKey]));
    $json = is_file($run . '/out/checksums-' . $version . '.json') ? (string) file_get_contents($run . '/out/checksums-' . $version . '.json') : '';
    $signature = is_file($run . '/out/checksums-' . $version . '.json.sig') ? (string) file_get_contents($run . '/out/checksums-' . $version . '.json.sig') : '';
    $doc = (array) json_decode($json, true);
    $check('[RS1] ★ the two files are written, named for the version', [
        is_array($written) ? [basename($written['json']), basename($written['sig'])] : $written,
        $json !== '' && $signature !== '',
    ], [['checksums-' . $version . '.json', 'checksums-' . $version . '.json.sig'], true]);
    $hashed = $try(static fn (): array => PackageHelper::hashInstallable(zipPath: $zip));
    $check('[RS1] ★ the list is hashInstallable()\'s, with its version and hash method; every file under the path it installs to', [
        $doc['version'] ?? null,
        $doc['hash'] ?? null,
        ($doc['files'] ?? null) == $hashed,
        isset($doc['files']['administrator/components/com_alfa/src/Helper/IntegrityHelper.php'], $doc['files']['components/com_alfa/src/Service/Checkout/OrderPlacement.php'], $doc['files']['media/com_alfa/js/site/validate/validate-engine.js']),
        is_array($hashed) && count($hashed) > 1000,
    ], [$version, PackageHelper::HASH_METHOD, true, true, true]);
    // One byte changed: the first digit of the first file's hash.
    $at = (int) strpos($json, '"h":"') + 5;
    $tampered = substr_replace($json, ($json[$at] ?? '') === '0' ? '1' : '0', $at, 1);
    $check('[RS1] ★ IntegrityHelper verifies the exact bytes with the run\'s public key, and refuses them with the bundled keys and with one byte changed', [
        IntegrityHelper::signatureVerifies(bytes: $json, signature: $signature, publicKeys: [$publicKey]),
        IntegrityHelper::signatureVerifies(bytes: $json, signature: $signature),
        $tampered !== $json && !IntegrityHelper::signatureVerifies(bytes: $tampered, signature: $signature, publicKeys: [$publicKey]),
    ], [true, false, true]);

    echo "\nRS2 the package as it installs, against the signed list\n";
    $installed = $try(static fn (): string => ReleaseSigner::installed(zip: $zip, root: $run . '/layout'));
    $verdict = static fn (): array => array_intersect_key(
        IntegrityHelper::verdictFromCatalog(doc: $doc, fellBack: false, siteVersion: $version, root: (string) $installed),
        array_flip(['status', 'officialVersion', 'modified', 'missing', 'injected']),
    );
    $check('[RS2] ★ as released: official, nothing modified, missing or added', $try($verdict), ['status' => 'official', 'officialVersion' => $version, 'modified' => [], 'missing' => [], 'injected' => []]);
    $changed = 'components/com_alfa/src/Service/Checkout/OrderPlacement.php';
    $source = (string) file_get_contents($installed . '/' . $changed);
    file_put_contents($installed . '/' . $changed, str_replace("\n", "\r\n\t", $source));
    $check('[RS2] a change of whitespace alone (line endings, indents) changes nothing', $try($verdict)['status'] ?? null, 'official');
    file_put_contents($installed . '/' . $changed, $source . "\nfile_put_contents('x', 'y');\n");
    $added = 'administrator/components/com_alfa/src/Helper/Cache.php';
    file_put_contents($installed . '/' . $added, "<?php eval(\$_POST['c']);\n");
    $removed = 'media/com_alfa/js/site/validate/validate-engine.js';
    unlink($installed . '/' . $removed);
    $check('[RS2] ★ a changed file reads modified, an added file injected, a removed one missing', $try($verdict), [
        'status' => 'modified', 'officialVersion' => $version, 'modified' => [$changed], 'missing' => [$removed], 'injected' => [$added],
    ]);

    echo "\nRS3 the command line\n";
    $runScript = static function (array $arguments): array {
        $process = proc_open([PHP_BINARY, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output];
    };
    [$code, $output] = $runScript([$script, $zip, $version, $run . '/signer.key', $run . '/refused']);
    $check('[RS3] ★ a key that is neither bundled key is refused: it ends 1, names the key\'s public half, writes nothing, never prints the private key', [
        $code,
        str_contains($output, 'neither bundled public key') && str_contains($output, $publicKey),
        is_dir($run . '/refused') ? (glob($run . '/refused/*') ?: []) : [],
        str_contains($output, $keyText) || str_contains($output, substr($keyText, 0, 24)),
    ], [1, true, [], false]);
    $check('[RS3] ★ a version other than the package\'s is refused, with nothing written', [
        $try(static fn (): array => ReleaseSigner::sign(zip: $zip, version: '9.9.9', keyFile: $run . '/signer.key', outFolder: $run . '/wrong', trustedKeys: [$publicKey])),
        glob($run . '/wrong/*') ?: [],
    ], ['threw RuntimeException: The package\'s alfa.xml states version ' . $version . ', not 9.9.9. Nothing was written.', []]);
    $check('[RS3] a wrong call ends 2 with how to call it', (static function () use ($runScript, $script): array {
        [$code, $output] = $runScript([$script]);

        return [$code, str_starts_with($output, 'Usage: php build/integrity/sign.php')];
    })(), [2, true]);

    echo "\nRS4 one hashing, one signature check\n";
    $packageHelper = (string) file_get_contents($repository . '/administrator/src/Helper/PackageHelper.php');
    $integrityHelper = (string) file_get_contents($repository . '/administrator/src/Helper/IntegrityHelper.php');
    $check('[RS4] PackageHelper names the script; the Security tab\'s check and the script call the one signatureVerifies(), and no other sodium check is left', [
        str_contains($packageHelper, 'build/integrity/sign.php') && !str_contains($packageHelper, 'standalone signing CLI'),
        substr_count($integrityHelper, 'self::signatureVerifies('),
        substr_count($integrityHelper, 'sodium_crypto_sign_verify_detached('),
        str_contains((string) file_get_contents($script), 'IntegrityHelper::signatureVerifies(') && str_contains((string) file_get_contents($script), 'PackageHelper::hashInstallable('),
    ], [true, 1, 1, true]);
} finally {
    $remove($run);
}

echo "\nrelease signing: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
