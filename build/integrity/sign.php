<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * THE RELEASE'S SIGNED CHECKSUMS: the list of files Tools > Security compares a site with.
 *
 * A site fetches checksums-<version>.json and checksums-<version>.json.sig from
 * https://cdn.alfacommerce.gr/com_alfa/integrity/ (IntegrityHelper), checks the detached ed25519 signature over the
 * exact bytes against the public keys the component bundles, and compares its files with the list. This script makes
 * those two files from the installable zip of a release:
 *
 *   php build/integrity/sign.php <installable.zip> <version> <private key file> [<output folder>]
 *
 *   installable.zip   the release's installable package, as published (alfa.xml at its root);
 *   version           the release's version, as the package's alfa.xml states it (3.0.0);
 *   private key file  the signer's ed25519 private key: the base64 of the 64-byte secret key or of the 32-byte seed, or
 *                     those bytes as they are. It must be one of the two whose public halves the component bundles
 *                     (IntegrityHelper::trustedPublicKeys()), and outside this repository;
 *   output folder     where the two files are written; the zip's folder when none is given.
 *
 * The list is made by PackageHelper::hashInstallable(), the one hashing the site's check compares with: every file of
 * the package, under the path it installs to, hashed by PackageHelper::contentHash(). Before it ends the script checks
 * what it wrote, read back from the disk, with IntegrityHelper's own checks: the signature verifies against the bundled
 * keys, and the package laid out as it installs is judged official, nothing modified, missing or added. When a check
 * fails, the two files are removed and the script ends with 1. The private key is never printed nor written anywhere;
 * a key whose public half is neither bundled key is refused before anything is written.
 *
 * Native PHP only (zip and sodium): the two classes are loaded from this repository alone, with no Joomla.
 *
 * @since  3.0.0
 */

namespace Alfa\Build\Integrity;

use Alfa\Component\Alfa\Administrator\Helper\IntegrityHelper;
use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;
use RuntimeException;
use ZipArchive;

\defined('_JEXEC') or \define('_JEXEC', 1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Alfa\\Component\\Alfa\\Administrator\\';

    if (str_starts_with($class, $prefix)) {
        $file = \dirname(__DIR__, 2) . '/administrator/src/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
});

/**
 * Signs a release's checksums. sign() is the whole of it; main() is the command line around it.
 *
 * @since  3.0.0
 */
final class ReleaseSigner
{
    /**
     * Make, sign, write and check the release's checksums.
     *
     * @param string $zip The installable zip.
     * @param string $version The release's version, as its alfa.xml states it.
     * @param string $keyFile The private key file.
     * @param string $outFolder Where the two files are written.
     * @param list<string>|null $trustedKeys The public keys a signer's key must match, base64; null for the bundled.
     *
     * @return array{json: string, sig: string, files: int} The two files written, and how many files the list holds.
     *
     * @throws RuntimeException When anything is refused or a check fails; nothing is left written then.
     *
     * @since  3.0.0
     */
    public static function sign(string $zip, string $version, string $keyFile, string $outFolder, ?array $trustedKeys = null): array
    {
        if (!\function_exists('sodium_crypto_sign_detached') || !class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP\'s sodium and zip extensions are needed.');
        }

        if (preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?$/', $version) !== 1) {
            throw new RuntimeException('The version "' . $version . '" is not a release version (3.0.0).');
        }

        $trustedKeys ??= IntegrityHelper::trustedPublicKeys();
        $secretKey = self::secretKey($keyFile);

        try {
            $publicKey = base64_encode(sodium_crypto_sign_publickey_from_secretkey($secretKey));

            if (!\in_array($publicKey, $trustedKeys, true)) {
                throw new RuntimeException('The key\'s public half, ' . $publicKey . ', is neither bundled public key (IntegrityHelper::trustedPublicKeys()): '
                    . 'a site would refuse what it signs. Nothing was written.');
            }

            $root = sys_get_temp_dir() . '/alfa-sign-' . bin2hex(random_bytes(6));

            try {
                $installed = self::installed($zip, $root);
                $packageVersion = self::packageVersion($root . '/package/alfa.xml');

                if ($packageVersion !== $version) {
                    throw new RuntimeException('The package\'s alfa.xml states version ' . $packageVersion . ', not ' . $version . '. Nothing was written.');
                }

                $files = PackageHelper::hashInstallable(zipPath: $zip);
                ksort($files);
                $json = json_encode(
                    ['version' => $version, 'generated' => gmdate('Y-m-d\TH:i:s\Z'), 'hash' => PackageHelper::HASH_METHOD, 'files' => $files],
                    JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
                ) . "\n";
                $signature = base64_encode(sodium_crypto_sign_detached($json, $secretKey)) . "\n";

                if (!is_dir($outFolder) && !@mkdir($outFolder, 0o755, true) && !is_dir($outFolder)) {
                    throw new RuntimeException('The output folder ' . $outFolder . ' cannot be made. Nothing was written.');
                }

                $jsonFile = rtrim($outFolder, '/') . '/checksums-' . $version . '.json';
                $sigFile = $jsonFile . '.sig';

                if (file_put_contents($jsonFile, $json) !== \strlen($json) || file_put_contents($sigFile, $signature) !== \strlen($signature)) {
                    @unlink($jsonFile);
                    @unlink($sigFile);

                    throw new RuntimeException('The two files could not be written to ' . $outFolder . '.');
                }

                $failure = self::check($jsonFile, $sigFile, $version, $installed, $trustedKeys);

                if ($failure !== null) {
                    @unlink($jsonFile);
                    @unlink($sigFile);

                    throw new RuntimeException('The check of what was written failed: ' . $failure . ' The two files were removed.');
                }

                return ['json' => $jsonFile, 'sig' => $sigFile, 'files' => \count($files)];
            } finally {
                self::remove($root);
            }
        } finally {
            sodium_memzero($secretKey);
        }
    }

    /**
     * The command line: the arguments, sign(), and what it says. Ends 0 when the two files are written and checked,
     * 1 when anything is refused, 2 on a wrong call.
     *
     * @param list<string> $argv The command line.
     *
     * @since  3.0.0
     */
    public static function main(array $argv): int
    {
        if (\count($argv) < 4 || \count($argv) > 5) {
            fwrite(STDERR, "Usage: php build/integrity/sign.php <installable.zip> <version> <private key file> [<output folder>]\n");

            return 2;
        }

        [, $zip, $version, $keyFile] = $argv;

        try {
            $written = self::sign(zip: $zip, version: $version, keyFile: $keyFile, outFolder: $argv[4] ?? \dirname($zip));
        } catch (RuntimeException $e) {
            fwrite(STDERR, $e->getMessage() . "\n");

            return 1;
        }

        echo 'Signed ', $written['files'], " files, checked against the bundled keys and the package as it installs:\n";
        echo '  ', $written['json'], "\n  ", $written['sig'], "\n";
        echo "Publish both to https://cdn.alfacommerce.gr/com_alfa/integrity/ ; for the newest release, also as checksums-latest.json and checksums-latest.json.sig.\n";

        return 0;
    }

    /**
     * The package laid out under $root as Joomla's installer lays it, from the zip extracted under $root/package: every
     * file under the path it installs to. The same map hashInstallable() hashes.
     *
     * @param string $zip The installable zip.
     * @param string $root A new folder of the run's own.
     *
     * @return string The installed tree's root.
     *
     * @since  3.0.0
     */
    public static function installed(string $zip, string $root): string
    {
        $archive = new ZipArchive();

        if (!is_file($zip) || $archive->open($zip) !== true) {
            throw new RuntimeException('The installable ' . $zip . ' cannot be opened. Nothing was written.');
        }

        @mkdir($root . '/package', 0o755, true);
        $archive->extractTo($root . '/package');
        $archive->close();

        if (!is_file($root . '/package/alfa.xml')) {
            throw new RuntimeException('The zip holds no alfa.xml at its root: it is not the installable package. Nothing was written.');
        }

        $entries = PackageHelper::enumerateFromPackage(packageRoot: $root . '/package')
            + PackageHelper::enumerateLibraryFiles(root: $root . '/package', fromPackage: true);

        foreach ($entries as $rel => $entry) {
            $target = $root . '/site/' . $rel;
            @mkdir(\dirname($target), 0o755, true);
            copy($entry['abs'], $target);
        }

        return $root . '/site';
    }

    /**
     * What is wrong with the written files, read back from the disk, by IntegrityHelper's own checks; null when
     * nothing is.
     *
     * @param string $jsonFile The checksums file.
     * @param string $sigFile Its signature.
     * @param string $version The release's version.
     * @param string $installed The package laid out as it installs.
     * @param list<string> $trustedKeys The keys the signature must verify against.
     *
     * @since  3.0.0
     */
    private static function check(string $jsonFile, string $sigFile, string $version, string $installed, array $trustedKeys): ?string
    {
        $json = (string) file_get_contents($jsonFile);

        if (!IntegrityHelper::signatureVerifies(bytes: $json, signature: (string) file_get_contents($sigFile), publicKeys: $trustedKeys)) {
            return 'the signature does not verify against the bundled keys.';
        }

        $doc = json_decode($json, true);
        $verdict = IntegrityHelper::verdictFromCatalog(doc: \is_array($doc) ? $doc : [], fellBack: false, siteVersion: $version, root: $installed);

        if (($verdict['status'] ?? '') !== 'official' || ($verdict['officialVersion'] ?? '') !== $version) {
            return 'the package as it installs reads ' . ($verdict['status'] ?? 'nothing') . ' ('
                . \count($verdict['modified'] ?? []) . ' modified, ' . \count($verdict['missing'] ?? []) . ' missing, '
                . \count($verdict['injected'] ?? []) . ' added).';
        }

        return null;
    }

    /**
     * The signer's ed25519 secret key from its file: the base64 of the 64-byte key or of the 32-byte seed, or those
     * bytes. The file must be outside this repository. Its content is never printed.
     *
     * @param string $keyFile The private key file.
     *
     * @since  3.0.0
     */
    private static function secretKey(string $keyFile): string
    {
        $real = realpath($keyFile);
        $repository = realpath(\dirname(__DIR__, 2));

        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new RuntimeException('The private key file ' . $keyFile . ' cannot be read. Nothing was written.');
        }

        if ($repository !== false && str_starts_with($real, $repository . '/')) {
            throw new RuntimeException('The private key file is inside this repository: keep it outside, where it can never be committed. Nothing was written.');
        }

        $content = (string) file_get_contents($real);
        $decoded = base64_decode(trim($content), true);
        $bytes = $decoded !== false && \in_array(\strlen($decoded), [SODIUM_CRYPTO_SIGN_SECRETKEYBYTES, SODIUM_CRYPTO_SIGN_SEEDBYTES], true) ? $decoded : $content;
        sodium_memzero($content);

        if (\strlen($bytes) === SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            $pair = sodium_crypto_sign_seed_keypair($bytes);
            sodium_memzero($bytes);
            $bytes = sodium_crypto_sign_secretkey($pair);
            sodium_memzero($pair);
        }

        if (\strlen($bytes) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('The private key file holds no ed25519 private key (the base64 of a 64-byte key or a 32-byte seed). Nothing was written.');
        }

        return $bytes;
    }

    /**
     * The version the package's manifest states.
     *
     * @param string $manifest The extracted alfa.xml.
     *
     * @since  3.0.0
     */
    private static function packageVersion(string $manifest): string
    {
        $xml = @simplexml_load_file($manifest);

        return $xml === false ? '' : trim((string) $xml->version);
    }

    /**
     * Remove a folder of the run's own, with all it holds.
     *
     * @param string $folder The folder.
     *
     * @since  3.0.0
     */
    private static function remove(string $folder): void
    {
        if (!is_dir($folder)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($folder);
    }
}

// Run from the command line as a script; a suite that loads this file calls ReleaseSigner itself.
if (PHP_SAPI === 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    exit(ReleaseSigner::main($argv));
}
