<?php

/**
 * AN IMAGE GIVEN BY ITS ADDRESS IS FETCHED WITHIN THE CODE'S SECONDS AND JOOMLA'S MEDIA LIMIT, THE LIMIT OF AN UPLOAD.
 *
 * The owner's decisions 2 and 8 of 11 Dec: the time allowed for a fetch (media_fetch_timeout) and the largest image
 * fetched (media_fetch_max_size) left the Options, with their group Images by URL. The code's 15 seconds stand
 * (MediaFetch::DEFAULT_SECONDS); the size is Joomla's Media limit (Joomla's Media Options, Maximum Size), 10 MB where
 * Joomla sets none, and an upload takes the same limit within PHP's: one reader for both (MediaLimits). The update
 * drops a stored value (script.php RETIRED_SETTINGS).
 *
 *   [IF1] ★ the Options hold neither setting nor their group, and the component's language no words of them; a
 *         fetch given no time takes 15 seconds, its redirects included
 *   [IF2] ★ a fetch that has not arrived within its seconds is refused, and the reason names the seconds and no
 *         setting; one that arrives within them is taken
 *   [IF3] ★ a fetch takes Joomla's Media limit: with 1 MB a body of 1.5 MB is refused, the reason naming 1 MB and
 *         Joomla's Media Options, and one of 0.5 MB is taken; with Joomla's 0 (no limit there) 10 MB stand
 *   [IF4] ★ an upload takes Joomla's Media limit within PHP's, PHP's alone with Joomla's 0; the Images tab and a
 *         variant's cell are given that limit, and the save refuses a larger image in the words they use
 *
 * The fetch is the shop's (MediaFetch); the address it fetches is a receiver of the suite's own: PHP's built-in server on
 * 127.0.0.1, at a free port, running receiver.php, which answers as the suite plans (after a wait, or a body of a given
 * size). The address guard is stood in for by a check that lets only that receiver through (the guard refuses a
 * loopback address, as it must). No database is read or written; the receiver's folder, in the system's temporary
 * folder, is removed at the end with the receiver stopped.
 *
 *   php tests/outbound/image-fetch-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/outbound/image-fetch-suite.php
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
$language = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($adminRoot . '/src/Service/Media/MediaFetch.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!\function_exists('curl_init')) {
    fwrite(STDERR, "PHP has no curl here: the fetch cannot run.\n");
    exit(2);
}

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot);
require $docroot . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/Components.php';
require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminRoot . '/src');

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaFetch;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaFetchRefused;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaLimits;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;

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

// The receiver: its folder, a free port, the server, stopped and removed at the end however the suite ends.
$dir = rtrim(sys_get_temp_dir(), '/') . '/alfa-image-fetch-suite-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
ProcessEnd::folder($dir);
$socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorText);

if ($socket === false) {
    fwrite(STDERR, "No free local port: {$errorText}\n");
    exit(2);
}

$port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
fclose($socket);
$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/receiver.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $dir . '/server.log', 'a'], 2 => ['file', $dir . '/server.log', 'a']],
    $pipes,
    $dir,
    ['RECEIVER_DIR' => $dir] + getenv(),
);

if (!\is_resource($server)) {
    fwrite(STDERR, "The receiver could not be started.\n");
    exit(2);
}

ProcessEnd::last('the image fetch suite\'s receiver', static function () use ($server): void {
    proc_terminate($server);
    proc_close($server);
});
$listening = false;

for ($try = 0; $try < 50 && !$listening; $try++) {
    $probe = @fsockopen('127.0.0.1', $port, $errorCode, $errorText, 0.2);

    if ($probe !== false) {
        fclose($probe);
        $listening = true;
    } else {
        usleep(100000);
    }
}

if (!$listening) {
    fwrite(STDERR, "The receiver did not listen on 127.0.0.1:{$port}.\n");
    exit(2);
}

// The receiver's next answers, in order.
$plan = static fn (array ...$answers) => file_put_contents($dir . '/plan.json', (string) json_encode($answers));
// The only address the stand-in guard lets through: the receiver.
$vet = static fn (string $url): array => ['host' => '127.0.0.1', 'port' => $port, 'ip' => '127.0.0.1'];
$address = 'http://127.0.0.1:' . $port . '/picture.png';

// The shop as the fetch reads it: the component's settings as a new shop has them, Joomla's Media limit as given
// (Joomla's Media Options, Maximum Size, in MB), and the application's temporary folder, the receiver's own (set by
// reflection: the fetch asks only for that).
$media = static fn (string $megabytes) => Components::set([
    'com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_media' => new ComponentRecord(['id' => 2, 'option' => 'com_media', 'enabled' => 1, 'params' => (string) json_encode(['upload_maxsize' => $megabytes])]),
]);
$media('10');
(new ReflectionProperty(Factory::class, 'application'))->setValue(null, new class ($dir) {
    public function __construct(private string $tmp)
    {
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $name === 'tmp_path' ? $this->tmp : $default;
    }
});

/**
 * One fetch: the file's size and type when it was taken, else the reason it was refused.
 *
 * @return array{taken: bool, bytes?: int, mime?: string, reason?: string}
 */
$fetch = static function (MediaFetch $fetcher, array $allowed) use ($address): array {
    try {
        $taken = $fetcher->fetch(url: $address, allowedMimes: $allowed);
        $bytes = (int) filesize($taken['file']);
        @unlink($taken['file']);

        return ['taken' => true, 'bytes' => $bytes, 'mime' => $taken['mime']];
    } catch (MediaFetchRefused $refused) {
        return ['taken' => false, 'reason' => $refused->getMessage()];
    }
};

echo "An image given by its address\n" . str_repeat('=', 70) . "\n";

// ── IF1 ─────────────────────────────────────────────────────────────────────
echo "IF1 the time for a fetch is the code's\n";
$config = simplexml_load_file($adminRoot . '/config.xml');
$strings = parse_ini_file($language, false, INI_SCANNER_RAW) ?: [];
$check('[IF1] ★ the Options hold neither the time for a fetch nor the largest image fetched, nor their group Images by URL, and the language no words of them', [
    \count($config === false ? [] : ($config->xpath('//field[@name="media_fetch_timeout" or @name="media_fetch_max_size"] | //fieldset[@name="mediazone_fetch"]') ?: [])),
    array_values(array_filter(array_keys($strings), static fn (string $key): bool => str_starts_with($key, 'COM_ALFA_MEDIA_CONFIG_FETCH') || str_starts_with($key, 'COM_ALFA_MEDIA_CONFIG_FIELDSET_FETCH'))),
], [0, []]);
$check('[IF1] ★ a fetch given no time takes 15 seconds, its redirects included', [
    (new ReflectionProperty(MediaFetch::class, 'seconds'))->getValue(new MediaFetch(vet: $vet)),
    MediaFetch::DEFAULT_SECONDS,
], [15, 15]);

// ── IF2 ─────────────────────────────────────────────────────────────────────
echo "IF2 a fetch past its seconds\n";
$plan(['sleep' => 3, 'pad' => 100]);
$started = microtime(true);
$late = $fetch(new MediaFetch(vet: $vet, seconds: 1), ['text/plain']);
$took = microtime(true) - $started;
$check('[IF2] ★ a fetch that has not arrived within its seconds is refused, the reason naming the seconds and no setting, and it stops when they are over', [
    $late,
    $took < 2.5,
], [['taken' => false, 'reason' => sprintf(MediaFetchRefused::TIMEOUT, 1)], true]);
$check('[IF2] the reason is said in its own words, with no Options in them', [MediaFetchRefused::TIMEOUT, str_contains(MediaFetchRefused::TIMEOUT, 'Options')], ['it did not arrive within %d seconds', false]);
// The receiver answers one request at a time: the late answer is over before the next one is asked.
usleep(2500000);
$plan(['sleep' => 0.2, 'pad' => 100]);
$check('[IF2] one that arrives within its seconds is taken', $fetch(new MediaFetch(vet: $vet, seconds: 5), ['text/plain']), ['taken' => true, 'bytes' => 100, 'mime' => 'text/plain']);

// ── IF3 ─────────────────────────────────────────────────────────────────────
echo "IF3 the fetch takes Joomla's Media limit\n";
$megabyte = 1048576;
$media('1');
$plan(['pad' => (int) (1.5 * $megabyte)], ['pad' => (int) (0.5 * $megabyte)]);
$check('[IF3] ★ Joomla\'s Media limit of 1 MB: a body of 1.5 MB is refused, the reason naming 1 MB and Joomla\'s Media Options; one of 0.5 MB is taken', [
    (new ReflectionProperty(MediaFetch::class, 'maxBytes'))->getValue(new MediaFetch(vet: $vet)),
    $fetch(new MediaFetch(vet: $vet), ['text/plain']),
    $fetch(new MediaFetch(vet: $vet), ['text/plain']),
], [$megabyte, ['taken' => false, 'reason' => 'the file is larger than 1 MB (Joomla\'s Media Options, Maximum Size)'], ['taken' => true, 'bytes' => (int) (0.5 * $megabyte), 'mime' => 'text/plain']]);
$media('0');
$check('[IF3] ★ with Joomla\'s 0, no limit there, a fetch keeps the code\'s 10 MB', [
    (new ReflectionProperty(MediaFetch::class, 'maxBytes'))->getValue(new MediaFetch(vet: $vet)),
    MediaLimits::fetch(),
    MediaLimits::FETCH_DEFAULT_MB,
], [10 * $megabyte, 10 * $megabyte, 10]);
$media('2.5');
$check('[IF3] Joomla\'s Media limit is read as Joomla reads it, the megabytes multiplied and the fraction of a byte dropped', MediaLimits::joomla(), (int) (2.5 * $megabyte));

// ── IF4 ─────────────────────────────────────────────────────────────────────
echo "IF4 an upload takes the same limit, within PHP's\n";
$php = MediaHelper::maxUploadBytes();
$within = static fn (int $joomla): int => ($limits = array_filter([$joomla, $php])) === [] ? 0 : min($limits);
$media('1');
$takesOne = MediaLimits::upload();
$media('0');
$takesNone = MediaLimits::upload();
$check('[IF4] ★ an upload takes Joomla\'s Media limit within PHP\'s (' . MediaLimits::megabytes($php) . ' here), and PHP\'s alone where Joomla sets none', [$takesOne, $takesNone], [$within($megabyte), $php]);
$grid = (string) file_get_contents($adminRoot . '/layouts/mediazone/grid.php');
$cells = (string) file_get_contents($adminRoot . '/tmpl/item/edit_combinations.php');
$helper = (string) file_get_contents($adminRoot . '/src/Helper/MediaHelper.php');
$check('[IF4] ★ the Images tab and a variant\'s cell are given that limit; the save refuses a larger image in the words they use, its size and the limit', [
    substr_count($grid, "addScriptOptions('com_alfa.maxUploadSize', MediaLimits::upload())"),
    substr_count($cells, "addScriptOptions('com_alfa.maxUploadSize', MediaLimits::upload())"),
    substr_count($grid . $cells, 'MediaHelper::maxUploadBytes()'),
    preg_match("/\\\$limit = MediaLimits::upload\(\);.*?if \(\\\$limit > 0 && \\\$bytes > \\\$limit\) \{\s*Factory::getApplication\(\)->enqueueMessage\(\s*Text::sprintf\('COM_ALFA_MEDIA_FILE_TOO_LARGE', htmlspecialchars\(\\\$sourceName, ENT_QUOTES, 'UTF-8'\), MediaLimits::megabytes\(\\\$bytes\), MediaLimits::megabytes\(\\\$limit\)\)/s", $helper),
    MediaLimits::megabytes((int) (1.5 * $megabyte)),
    isset($strings['COM_ALFA_MEDIA_FILE_TOO_LARGE']),
], [1, 1, 0, 1, '1.5 MB', true]);

echo "\nimage fetch: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
