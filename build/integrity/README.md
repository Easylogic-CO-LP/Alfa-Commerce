# Signing a release's checksums

Tools > Security on every site compares the site's files with the signed list of files of the release it runs, fetched from https://cdn.alfacommerce.gr/com_alfa/integrity/. Each release needs that list, made and signed with `sign.php`:

1. Build the release's installable zip, exactly as it will be published.
2. Run, from the repository, with the private key file kept outside it:

       php build/integrity/sign.php <installable zip> <version> <private key file> [<output folder>]

   The version is the one the zip's alfa.xml states. The key file holds the signer's ed25519 private key, as base64 (the 64-byte key or the 32-byte seed) or as those bytes. It must be one of the two keys whose public halves the component bundles (`IntegrityHelper::trustedPublicKeys()`); any other is refused before anything is written. The key is never printed.
3. Publish the two files it writes, `checksums-<version>.json` and `checksums-<version>.json.sig`, to https://cdn.alfacommerce.gr/com_alfa/integrity/. For the newest release, publish the same two files as `checksums-latest.json` and `checksums-latest.json.sig` too.

Before it ends, the script reads back what it wrote and checks it as a site does: the signature against the bundled keys, and the package laid out as it installs, which must read official. It ends with 0 only then; with any other end there is nothing to publish.

The suite `tests/tools/release-signing-suite.php` proves the script with a key pair of its own.
