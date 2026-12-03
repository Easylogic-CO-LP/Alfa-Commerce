<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Download;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Uri\Uri;
use RuntimeException;
use Throwable;

/**
 * Whether the download store refuses direct HTTP access, found out by asking the web server.
 *
 * Purchased files reach a buyer only through the download controller, which checks the grant,
 * the order and the buyer first. A store inside the public web root carries deny files
 * (`.htaccess`, `web.config`), but a web server that ignores them (nginx does) would hand any
 * object to anyone who has its path. So the protection is never assumed from the server's
 * name: a canary file with random content is put in the store and requested at its public URL
 * from the server side. The store is VERIFIED when the canary does not come back while a file
 * the package ships to the public media folder does (so the refusal is the store's, and the
 * request reached the site at all); EXPOSED when the canary's bytes come back; UNVERIFIED when
 * the request could not be made or the control file did not come back either. A store outside
 * the public web root has no URL and is not probed (OUTSIDE). Redirects are not followed: a
 * redirect answering either request may lead to another server, whose answer says nothing about
 * this one, so it leaves the store UNVERIFIED.
 *
 * The canary's name is random and is no storage key, so it can never be served or sold, and it
 * is deleted as soon as the answer is in. The result is recorded as `downloads_protection` in
 * `#__alfa_meta` (state, when, which URL, which store). The probe runs on these occasions only:
 * install, update, a change of the store's path, the first file written into a store that had
 * nothing to protect, and "Check again".
 * A path change is seen by the first administrator page that resolves the store
 * ({@see self::current()}); nothing probes on a schedule or on other page loads, and never on a
 * storefront request. A result that is not verified stays a security warning on every Alfa
 * administrator page, the dashboard, the product's Downloads panel and the Options until a
 * later check verifies the store or its path moves outside the public web root.
 *
 * The check can be switched off in Options > Downloads ({@see self::isOn()}): then only "Check
 * again" probes, and nothing is said anywhere but in the Options, which show the last recorded
 * result. While the store has nothing to protect (no file of a product, none an order hands out,
 * no other file in its folder: {@see self::hasFiles()}) nothing probes either and nothing is said;
 * the first file written into the store is checked at once ({@see self::fileAdded()}). A result that
 * cannot be saved is never verified: it is kept for the request and said, and the next page,
 * finding nothing recorded, says the store is unchecked instead of probing again. The raw
 * reason of any failure goes to the downloads log, never into the message.
 *
 * Random extensionless object names stay a second line of defence only.
 *
 * Feature-specific to Downloads by design; a candidate for a shared environment and security
 * capability checker later.
 *
 * @since  2.0.0
 */
class StoreProtection
{
    /**
     * The `#__alfa_meta` row that holds the last result, as JSON.
     */
    public const META_RESULT = 'downloads_protection';

    /**
     * The Option that switches the check (Options > Downloads): 1, the default, probes on the
     * occasions above and says a result that is not verified; 0 leaves the probe to Check again
     * and says nothing outside the Options.
     */
    public const OPTION_CHECK = 'downloads_protection_check';

    /**
     * Seconds a probe request may take.
     */
    public const TIMEOUT = 5;

    /**
     * The control: a file the package ships to the public media folder, compared byte for byte.
     */
    public const CONTROL_FILE = 'media/com_alfa/images/placeholders/no-image.webp';

    /**
     * The canary's name: this prefix and 32 random hex characters. One a stopped probe left behind
     * is no file of the store.
     */
    private const PROBE_PREFIX = 'probe-';

    public const STATE_VERIFIED = 'verified';

    public const STATE_EXPOSED = 'exposed';

    public const STATE_UNVERIFIED = 'unverified';

    public const STATE_OUTSIDE = 'outside';

    /**
     * This request's answers by store root, saved or not: a page asks at most once.
     *
     * @var array<string, object>
     */
    private static array $answers = [];

    /**
     * Whether the store has anything to protect, as this request found it; null until asked.
     */
    private static ?bool $hasFiles = null;

    /**
     * @param string|null $knownRoot The store root when the caller has settled it already (the
     *                               installer, before the Options are readable); null resolves it.
     *
     * @since  2.0.0
     */
    public function __construct(private readonly ?string $knownRoot = null)
    {
    }

    /**
     * Whether the check is on: the one reader of the switch in Options > Downloads, for the
     * administrator pages, the layout of the protection and the installation steps. On unless the
     * shop turned it off; an Option not stored yet reads as installed ({@see ComponentOptions::defaults()}).
     *
     * @since  2.2.1
     */
    public static function isOn(): bool
    {
        return (int) ComponentHelper::getParams('com_alfa')->get(self::OPTION_CHECK, ComponentOptions::defaults()[self::OPTION_CHECK]) === 1;
    }

    /**
     * Whether the store has anything to protect: a file of a product, a file an order still hands
     * out, or any other file in the store's folder (one a removed product file left there, one put
     * there by hand), since a web server that ignores the deny files hands out any of them. The two
     * download tables answer first, in one query; only when they name nothing is the folder read,
     * up to its first file. The answer is kept for the rest of the request.
     *
     * @since  2.2.1
     */
    public static function hasFiles(): bool
    {
        return self::$hasFiles ??= self::findFiles(except: null);
    }

    /**
     * An object was written into the store ({@see Storage::put()}, the store's one writer). The
     * first one, into a store that had nothing to protect, is the moment the protection starts to
     * matter: with the check on, the store is checked now, once. From then on the store has
     * something to protect. Never fails the write: the reason of a failure goes to the downloads
     * log, and the store stays unchecked until Check again.
     *
     * @param string $object The absolute path of the object just written, which is not counted.
     *
     * @since  2.2.1
     */
    public static function fileAdded(string $object): void
    {
        try {
            $first = !(self::$hasFiles ?? self::findFiles(except: $object));
            self::$hasFiles = true;

            if ($first && self::isOn()) {
                (new self())->check();
            }
        } catch (Throwable $e) {
            Log::add(entry: 'Download store protection: the check of the first file failed: ' . ErrorText::of($e), priority: Log::WARNING, category: 'com_alfa.downloads');
        }
    }

    /**
     * The answer of {@see self::hasFiles()}, worked out.
     *
     * @param string|null $except An absolute path in the store not to count, or null.
     *
     * @since  2.2.1
     */
    private static function findFiles(?string $except): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $any = static fn (string $table): string => (string) $db->createQuery()->select('1')->from($db->quoteName($table));

        $named = (bool) $db->setQuery(
            $db->createQuery()
                ->select('EXISTS (' . $any('#__alfa_item_downloads') . ') OR EXISTS (' . $any('#__alfa_order_downloads') . ')'),
        )->loadResult();

        return $named || self::holdsFile(folder: Storage::currentRoot(), except: $except);
    }

    /**
     * Whether a store's folder holds a file, read folder by folder until the first one: the deny
     * files of its root and a canary a stopped probe left there do not count, nor do empty
     * folders; a symbolic link counts (a web server may follow it) and is not followed here. A
     * folder that cannot be read may hold files, so it counts.
     *
     * @param string|null $folder The store's root, or null when no store was ever set up.
     * @param string|null $except An absolute path not to count, or null.
     *
     * @since  2.2.1
     */
    private static function holdsFile(?string $folder, ?string $except): bool
    {
        if ($folder === null || !is_dir($folder)) {
            return false;
        }

        $pending = [$folder];

        while ($pending !== []) {
            $dir = array_pop($pending);
            $handle = @opendir($dir);

            if ($handle === false) {
                return true;
            }

            try {
                while (($entry = readdir($handle)) !== false) {
                    $path = $dir . '/' . $entry;

                    if ($entry === '.' || $entry === '..' || $path === $except) {
                        continue;
                    }

                    if (!is_link($path) && is_dir($path)) {
                        $pending[] = $path;

                        continue;
                    }

                    if ($dir === $folder && (\in_array($entry, Storage::GUARD_FILES, true) || preg_match('/^' . self::PROBE_PREFIX . '[0-9a-f]{32}$/', $entry))) {
                        continue;
                    }

                    return true;
                }
            } finally {
                closedir($handle);
            }
        }

        return false;
    }

    /**
     * The last recorded result, or null when none is.
     *
     * @return object{state: string, root: string, url: string, checked_at: string, detail: string}|null
     *
     * @since  2.0.0
     */
    public function status(): ?object
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $json = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__alfa_meta'))
                ->where($db->quoteName('name') . ' = ' . $db->quote(self::META_RESULT)),
        )->loadResult();

        $result = \is_string($json) ? json_decode($json) : null;

        return \is_object($result) && isset($result->state, $result->root) ? $result : null;
    }

    /**
     * Administrator pages: the result for the store as it is now. A path that is not the one last
     * checked is a path change, and is checked; a store outside the public web root is answered
     * without a request. With nothing recorded for a store inside the web root (never checked, or
     * the result could not be saved) a page load is no reason to probe: the store is unverified
     * until Check again.
     *
     * @since  2.0.0
     */
    public function current(): object
    {
        $root = $this->root();
        $known = $this->remembered(root: $root);

        if ($known !== null) {
            return $known;
        }

        $result = $this->status();

        if ($result !== null && $result->root === $root) {
            $this->remember(result: $result);

            return $result;
        }

        if ($result !== null || $this->relativeTo(path: $root, base: $this->publicRoot()) === null) {
            return $this->check();
        }

        $unchecked = $this->blank(root: $root);
        $unchecked->detail = 'no check of this store is recorded (none ran, or its result could not be saved)';
        $this->remember(result: $unchecked);

        return $unchecked;
    }

    /**
     * Ask now, record the answer and return it.
     *
     * @since  2.0.0
     */
    public function check(): object
    {
        $result = $this->blank(root: $this->root());
        $this->ask(result: $result);

        try {
            $this->record(result: $result);
        } catch (Throwable $e) {
            // Unsaved, nothing would say the store was checked: never verified, and said. The
            // earlier result goes too: left behind, it would read as another path's on every page,
            // and every page would probe again.
            $this->log(what: 'the protection result could not be saved', error: $e);
            $this->forget();

            if ($result->state !== self::STATE_EXPOSED) {
                $result->state = self::STATE_UNVERIFIED;
            }

            $result->detail = ltrim($result->detail . '; the result could not be saved in the database', '; ');
        }

        $this->remember(result: $result);

        return $result;
    }

    /**
     * The probe: fills the result's state, URL and detail.
     *
     * @param object $result A result of {@see self::blank()}.
     *
     * @since  2.0.0
     */
    private function ask(object $result): void
    {
        $public = $this->publicRoot();
        $relative = $this->relativeTo(path: $result->root, base: $public);

        if ($relative === null) {
            $result->state = self::STATE_OUTSIDE;

            return;
        }

        try {
            $site = $this->siteUrl();
        } catch (Throwable $e) {
            $this->log(what: 'the site address could not be read', error: $e);
            $result->detail = 'the site address could not be read';

            return;
        }

        if ($site === null) {
            $result->detail = 'an install from the command line does not know the site address (live_site is empty)';

            return;
        }

        $name = self::PROBE_PREFIX . bin2hex(random_bytes(16));
        $canary = 'download-store-probe ' . bin2hex(random_bytes(32));
        $path = $result->root . '/' . $name;
        $result->url = $site . $this->urlPath(relative: $relative . '/' . $name);

        try {
            if ($this->writeCanary(path: $path, content: $canary) !== \strlen($canary)) {
                $result->detail = 'the probe file could not be written into the store';

                return;
            }

            $answer = $this->fetch(url: $result->url);

            if ($answer['code'] >= 300 && $answer['code'] < 400) {
                $result->detail = 'HTTP ' . $answer['code'] . ' for the probe file: a redirect is not followed, so it proves nothing';

                return;
            }

            if ($answer['body'] === $canary) {
                $result->state = self::STATE_EXPOSED;
                $result->detail = 'HTTP ' . $answer['code'] . ': the probe file came back';

                return;
            }

            $control = $this->fetch(url: $site . $this->urlPath(relative: self::CONTROL_FILE));
            $expected = @file_get_contents($public . '/' . self::CONTROL_FILE);

            if ($control['code'] === 200 && \is_string($expected) && $control['body'] === $expected) {
                $result->state = self::STATE_VERIFIED;
                $result->detail = 'HTTP ' . $answer['code'] . ' for the probe file; the public control file came back';

                return;
            }

            $result->detail = 'HTTP ' . $answer['code'] . ' for the probe file, but the public control file did not come back either (HTTP '
                . $control['code'] . ($control['code'] >= 300 && $control['code'] < 400 ? ', a redirect, not followed' : '')
                . '), so the refusal proves nothing';
        } catch (Throwable $e) {
            $this->log(what: 'the probe request failed (' . $result->url . ')', error: $e);
            $result->detail = 'the site did not answer at its own address';
        } finally {
            @unlink($path);
        }
    }

    /**
     * A result not yet asked: unverified, now.
     *
     * @param string $root Absolute store root.
     *
     * @since  2.0.0
     */
    private function blank(string $root): object
    {
        return (object) [
            'state' => self::STATE_UNVERIFIED,
            'root' => $root,
            'url' => '',
            'checked_at' => gmdate('Y-m-d H:i:s'),
            'detail' => '',
        ];
    }

    /**
     * The security warning for a result, or null when it needs none: the plain words of the
     * result, the nginx rule behind a "Server rule" line and the links to the Options' Downloads
     * tab, as the layout downloads.warning renders them (the administrator pages enqueue it as it
     * is; the dashboard, the product's Downloads panel and the Options show it with Check again).
     *
     * @param object $result A result of {@see self::check()}.
     *
     * @since  2.0.0
     */
    public function warning(object $result): ?string
    {
        $text = $this->sentence(result: $result, html: true);

        if ($text === null) {
            return null;
        }

        return LayoutHelper::render(
            layoutFile: 'downloads.warning',
            displayData: ['text' => $text, 'rule' => $this->locationRule(root: (string) $result->root), 'offerOff' => self::isOn()],
            options: ['component' => 'com_alfa', 'client' => 1],
        );
    }

    /**
     * The warning's sentence for a result, or null when it needs none: an exposed store names the folder, the address
     * that answered and when; an unverified one the folder, why and when. For a page the values are escaped and the
     * sentence keeps its markup; as plain text it has none.
     *
     * @param object $result A result of {@see self::check()}.
     * @param bool $html Whether the sentence goes into a page.
     *
     * @since  2.3.0
     */
    public function sentence(object $result, bool $html): ?string
    {
        $key = match ($result->state) {
            self::STATE_EXPOSED => 'COM_ALFA_DOWNLOADS_PROTECTION_EXPOSED',
            self::STATE_UNVERIFIED => 'COM_ALFA_DOWNLOADS_PROTECTION_UNVERIFIED',
            default => null,
        };

        if ($key === null) {
            return null;
        }

        $values = [(string) $result->root, (string) ($result->state === self::STATE_EXPOSED ? $result->url : $result->detail), $result->checked_at . ' UTC'];

        if ($html) {
            return Text::sprintf($key, ...array_map(static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), $values));
        }

        $plain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(Text::_($key)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return sprintf($plain, ...$values);
    }

    /**
     * The nginx rule that refuses the store, for the warning.
     *
     * @param string $root Absolute store root.
     *
     * @since  2.0.0
     */
    public function locationRule(string $root): string
    {
        $relative = $this->relativeTo(path: $root, base: $this->publicRoot());

        try {
            $base = rtrim((string) parse_url((string) $this->siteUrl(), PHP_URL_PATH), '/');
        } catch (Throwable) {
            $base = '';
        }

        return 'location ^~ ' . $base . '/' . ($relative ?? basename($root)) . '/ { deny all; }';
    }

    /**
     * The store root.
     *
     * @since  2.0.0
     */
    protected function root(): string
    {
        return $this->knownRoot ?? Storage::root();
    }

    /**
     * The public web root: where URLs start.
     *
     * @since  2.0.0
     */
    protected function publicRoot(): string
    {
        return rtrim(\defined('JPATH_PUBLIC') ? JPATH_PUBLIC : JPATH_ROOT, '/\\');
    }

    /**
     * The site's public address with a trailing slash, or null where it is not known. A
     * command-line run knows only live_site (and has no address without it).
     *
     * @since  2.0.0
     */
    protected function siteUrl(): ?string
    {
        $app = Factory::getApplication();

        if ($app->isClient('cli')) {
            $live = trim((string) $app->get('live_site', ''));

            return $live === '' ? null : rtrim($live, '/') . '/';
        }

        return rtrim(Uri::root(), '/') . '/';
    }

    /**
     * GET a URL from the server side. A redirect is returned as it is, never followed.
     *
     * @param string $url Absolute URL.
     *
     * @return array{code: int, body: string}
     *
     * @throws RuntimeException When no answer came back.
     *
     * @since  2.0.0
     */
    protected function fetch(string $url): array
    {
        $response = HttpFactory::getHttp(['follow_location' => false])->get($url, [], self::TIMEOUT);

        return ['code' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }

    /**
     * Record a result.
     *
     * @param object $result A result of {@see self::check()}.
     *
     * @since  2.0.0
     */
    protected function record(object $result): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $json = json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $exists = $db->setQuery(
            $db->createQuery()
                ->select('1')
                ->from($db->quoteName('#__alfa_meta'))
                ->where($db->quoteName('name') . ' = ' . $db->quote(self::META_RESULT)),
        )->loadResult();

        $query = $db->createQuery();

        if ($exists) {
            $query->update($db->quoteName('#__alfa_meta'))
                ->set($db->quoteName('value') . ' = ' . $db->quote($json))
                ->where($db->quoteName('name') . ' = ' . $db->quote(self::META_RESULT));
        } else {
            $query->insert($db->quoteName('#__alfa_meta'))
                ->columns($db->quoteName(['name', 'value']))
                ->values($db->quote(self::META_RESULT) . ', ' . $db->quote($json));
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Delete the recorded result (a DELETE still works where a too-long UPDATE does not).
     *
     * @since  2.0.0
     */
    protected function forget(): void
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__alfa_meta'))
                    ->where($db->quoteName('name') . ' = ' . $db->quote(self::META_RESULT)),
            )->execute();
        } catch (Throwable $e) {
            $this->log(what: 'the earlier protection result could not be removed', error: $e);
        }
    }

    /**
     * Write the canary.
     *
     * @param string $path Absolute path.
     * @param string $content The canary's content.
     *
     * @return int|false Bytes written.
     *
     * @since  2.0.0
     */
    protected function writeCanary(string $path, string $content): int|false
    {
        return @file_put_contents($path, $content);
    }

    /**
     * This request's answer for a store root, or null.
     *
     * @param string $root Absolute store root.
     *
     * @since  2.0.0
     */
    protected function remembered(string $root): ?object
    {
        return self::$answers[$root] ?? null;
    }

    /**
     * Keep an answer for the rest of the request.
     *
     * @param object $result A result.
     *
     * @since  2.0.0
     */
    protected function remember(object $result): void
    {
        self::$answers[(string) $result->root] = $result;
    }

    /**
     * Put a failure's own words in the downloads log, where they belong.
     *
     * @param string $what What failed.
     * @param Throwable $error Why.
     *
     * @since  2.0.0
     */
    private function log(string $what, Throwable $error): void
    {
        Log::add(entry: 'Download store protection: ' . $what . ': ' . ErrorText::of($error), priority: Log::WARNING, category: 'com_alfa.downloads');
    }

    /**
     * A path relative to a base it lies inside, or null when it lies outside.
     *
     * @param string $path Absolute path.
     * @param string $base Absolute base.
     *
     * @since  2.0.0
     */
    private function relativeTo(string $path, string $base): ?string
    {
        $path = rtrim((string) (realpath($path) ?: $path), '/\\');
        $base = rtrim((string) (realpath($base) ?: $base), '/\\');

        return str_starts_with($path, $base . '/') ? substr($path, \strlen($base) + 1) : null;
    }

    /**
     * A relative filesystem path as a URL path, each segment encoded.
     *
     * @param string $relative Relative path.
     *
     * @since  2.0.0
     */
    private function urlPath(string $relative): string
    {
        return implode('/', array_map('rawurlencode', explode('/', str_replace('\\', '/', $relative))));
    }
}
