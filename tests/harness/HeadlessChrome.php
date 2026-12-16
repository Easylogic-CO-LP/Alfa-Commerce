<?php

/**
 * HEADLESS CHROME FOR THE SUITES THAT MEASURE A PAGE: one way to open a page the suite wrote and read what Chrome made
 * of it, shared by every suite that does, so none keeps a copy of its own.
 *
 *   HeadlessChrome::binary()                    the Chrome there is: CHROME_BIN names one (none: there is none),
 *                                               else the usual places, else the first on the PATH; '' when there is none
 *   HeadlessChrome::exitCode($fail, $unmeasured)
 *                                               how such a suite ends: 1 when a check failed; 2 when there is no
 *                                               Chrome, said on its last line, "skipped: environment" and the checks
 *                                               not measured (the runner's SKIPPED, never a pass); else 0
 *   HeadlessChrome::dom($html, $width)          the page's DOM once its scripts ran
 *   HeadlessChrome::picture($html, $width)      the page's picture, as a GD image
 *   HeadlessChrome::session($html, $steps, $scheme)
 *                                               the page opened through Chrome's DevTools protocol, the device's
 *                                               appearance set as Chrome's Developer Tools set it (Rendering, Emulate
 *                                               CSS media feature prefers-color-scheme); $steps gets the tab and
 *                                               returns what the suite judges: $tab->evaluate($js) runs a script in the
 *                                               page and returns its value, $tab->key('Escape') presses a key as the
 *                                               keyboard does (a trusted event: a dialog's Escape answers it),
 *                                               $tab->wait($ms) lets the page run, $tab->open($url) opens another
 *                                               page in it (one a suite serves), and $tab->requests() is every
 *                                               address the page has asked for since, whatever the answer.
 *
 * Chrome lays out --dump-dom and --screenshot in windows of different heights, so a picture is read for itself, never
 * with the geometry of a DOM read. Each page is written to a folder of its own in the system temp folder, where Chrome
 * keeps the run's profile (160 MB).
 *
 * NOTHING IS LEFT. A read ends its Chrome and removes its folder (end()). A suite that stops while a page is open (an
 * exit, a fatal error, memory exhausted, a closed pipe, its time run out, a signal) does it as it ends (harness
 * ProcessEnd). Only a kill PHP does not see leaves them (SIGKILL, and a command line's time limit, perl's alarm, whose
 * signal is PHP's own time limit on some systems): the folder's name holds the process that made it, and the next
 * process that opens a page ends the Chrome and removes the folder of each one that no longer lives (sweep()).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

require_once __DIR__ . '/ProcessEnd.php';

final class HeadlessChrome
{
    /** Where a page's folder is, after the temp folder: this, the process that made it, a dash, eight hex digits. */
    private const FOLDER = '/alfa-chrome-';

    /** Seconds a Chrome asked to end has for it: it removes what it keeps outside its profile. Then it is killed. */
    private const GRACE = 5;

    /** Seconds after which a folder is a dead process's whatever its name says: no suite runs so long. */
    private const DAY = 86400;

    /** @var array<string, resource|null> The folders of this process's open pages, each with its Chrome once started. */
    private static array $open = [];

    /** The process the open pages are of, whose end ends them: a forked one has none of its parent's. */
    private static int $pid = 0;

    /**
     * The flags every run of Chrome takes: headless, one pixel a point, nothing of the user's.
     *
     * @var string[]
     */
    private const FLAGS = [
        '--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
        '--disable-extensions', '--allow-file-access-from-files', '--force-device-scale-factor=1',
    ];

    /**
     * The places Chrome installs, looked at in this order after CHROME_BIN.
     *
     * @var string[]
     */
    private const PLACES = [
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/Applications/Chromium.app/Contents/MacOS/Chromium',
        '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/usr/bin/chromium', '/usr/bin/chromium-browser',
    ];

    /**
     * The Chrome there is: the one CHROME_BIN names, else the first of the usual places, else the first on the PATH.
     * CHROME_BIN=none says there is none, to see how a suite ends on a machine without it.
     *
     * @return string Its path, '' when there is none.
     */
    public static function binary(): string
    {
        $named = (string) getenv('CHROME_BIN');

        if ($named === 'none') {
            return '';
        }

        foreach ([$named, ...self::PLACES] as $candidate) {
            if ($candidate !== '' && is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return trim((string) shell_exec('command -v google-chrome google-chrome-stable chromium chromium-browser 2>/dev/null | head -1'));
    }

    /**
     * How a suite that measures in Chrome ends, after its count line. A check that failed fails it. Without Chrome its
     * last line says so, "skipped: environment" and the checks it could not measure, and it exits 2, which the runner
     * (tests/harness/SuiteRun.php) reads as SKIPPED: the checks that need Chrome are never counted as passed.
     *
     * @param int $fail The checks that failed.
     * @param string[] $unmeasured The checks that need Chrome, by label, when there is none.
     *
     * @return int The exit code: 1 failed, 2 skipped for its environment, 0 passed.
     */
    public static function exitCode(int $fail, array $unmeasured): int
    {
        if ($fail > 0) {
            return 1;
        }

        if ($unmeasured === []) {
            return 0;
        }

        echo 'skipped: environment, no headless Chrome here (CHROME_BIN names one): not measured ' . implode(', ', $unmeasured) . "\n";

        return 2;
    }

    /**
     * The page's DOM once its scripts ran.
     *
     * @param string $html The page.
     * @param int $width The window's width (Chrome keeps it at least 500).
     *
     * @return string|null The DOM, or null when Chrome gave nothing.
     */
    public static function dom(string $html, int $width = 1280): ?string
    {
        $result = self::once($html, $width, false);

        return \is_string($result) ? $result : null;
    }

    /**
     * The page's picture.
     *
     * @param string $html The page.
     * @param int $width The window's width.
     *
     * @return \GdImage|null The picture, or null when Chrome gave nothing.
     */
    public static function picture(string $html, int $width = 1280): ?\GdImage
    {
        $result = self::once($html, $width, true);

        return $result instanceof \GdImage ? $result : null;
    }

    /**
     * The page opened through the DevTools protocol, for a suite that acts on it.
     *
     * @param string $html The page.
     * @param callable(HeadlessChromeTab): mixed $steps What the suite does on the loaded page, and what it returns.
     * @param string $scheme The device's appearance: light or dark.
     *
     * @return mixed What $steps returned, or null when Chrome gave nothing.
     */
    public static function session(string $html, callable $steps, string $scheme = 'light'): mixed
    {
        $folder = self::folder($html);
        $tab = null;

        try {
            self::start($folder, ['--window-size=1280,800', '--remote-debugging-port=0', 'about:blank']);

            // Chrome writes the port it listens on into its profile.
            $deadline = microtime(true) + 30;
            $port = 0;

            while ($port === 0 && microtime(true) < $deadline) {
                $port = (int) ((@file($folder . '/profile/DevToolsActivePort', FILE_IGNORE_NEW_LINES) ?: [])[0] ?? 0);
                $port === 0 && usleep(100000);
            }

            $tab = $port === 0 ? null : HeadlessChromeTab::connect($port);

            if ($tab === null) {
                return null;
            }

            $tab->call('Page.enable');
            $tab->call('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-color-scheme', 'value' => $scheme]]]);
            $tab->call('Page.navigate', ['url' => 'file://' . $folder . '/page.html']);
            $tab->await('Page.loadEventFired');

            return $steps($tab);
        } catch (\RuntimeException) {
            return null;
        } finally {
            $tab?->close();
            self::end($folder);
        }
    }

    /**
     * One run of Chrome that prints the DOM or takes the picture, and ends.
     *
     * @return string|\GdImage|null
     */
    private static function once(string $html, int $width, bool $picture): string|\GdImage|null
    {
        $folder = self::folder($html);

        try {
            self::start($folder, [
                '--window-size=' . $width . ',800', '--virtual-time-budget=2000',
                $picture ? '--screenshot=' . $folder . '/page.png' : '--dump-dom', 'file://' . $folder . '/page.html',
            ]);
            $until = microtime(true) + 60;

            // Watched, not waited on, so a signal to the suite is answered meanwhile.
            while (proc_get_status(self::$open[$folder])['running'] && microtime(true) < $until) {
                usleep(20000);
            }

            if ($picture) {
                return is_file($folder . '/page.png') ? (imagecreatefrompng($folder . '/page.png') ?: null) : null;
            }

            $dom = rtrim((string) @file_get_contents($folder . '/said'));

            return $dom === '' ? null : implode("\n", array_map(rtrim(...), explode("\n", $dom)));
        } finally {
            self::end($folder);
        }
    }

    /**
     * Chrome started on a page's folder, with no shell between: its profile is there, and what it prints, in "said".
     *
     * @param string[] $arguments The flags of this run and the address.
     */
    private static function start(string $folder, array $arguments): void
    {
        $process = proc_open(
            [self::binary(), ...self::FLAGS, '--user-data-dir=' . $folder . '/profile', ...$arguments],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $folder . '/said', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );

        if ($process === false) {
            throw new \RuntimeException('Chrome was not started');
        }

        self::$open[$folder] = $process;
    }

    /**
     * End a page: its Chrome asked to end, killed with its helpers when it has not within GRACE, and the folder removed.
     * The Chrome of a dead process is no child of this one: it is found by the profile its command names.
     */
    private static function end(string $folder): void
    {
        $process = self::$open[$folder] ?? null;
        unset(self::$open[$folder]);
        $profile = '--user-data-dir=' . $folder . '/profile';

        if (\is_resource($process)) {
            proc_terminate($process);
        } elseif (self::told('pgrep', '-f', '--', $profile)) {
            self::told('pkill', '-TERM', '-o', '-f', '--', $profile);
        }

        $until = microtime(true) + self::GRACE;

        while ((\is_resource($process) && proc_get_status($process)['running']) || self::told('pgrep', '-f', '--', $profile)) {
            if (microtime(true) > $until) {
                self::told('pkill', '-KILL', '-f', '--', $profile);

                break;
            }

            usleep(20000);
        }

        \is_resource($process) && proc_close($process);

        // A helper on its way out may still write a file as the folder goes.
        for ($turn = 0; $turn < 50 && is_dir($folder); $turn++) {
            $turn > 0 && usleep(100000);
            self::told('rm', '-rf', '--', $folder);
            clearstatcache();
        }
    }

    /** A command run with no shell, whose words would hold the profile it looks for; whether it answered 0. */
    private static function told(string ...$command): bool
    {
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);

        return \is_resource($process) && proc_close($process) === 0;
    }

    /**
     * End what a process that was killed left: its Chrome and its folder. A folder of a process that lives is its own.
     */
    private static function sweep(): void
    {
        foreach (glob(sys_get_temp_dir() . self::FOLDER . '*', GLOB_ONLYDIR) ?: [] as $folder) {
            // Another user's is not this one's to remove.
            if (preg_match('~' . self::FOLDER . '(?:(\d+)-)?[0-9a-f]{8}$~', $folder, $named) !== 1 || !is_writable($folder)) {
                continue;
            }

            $age = time() - (int) @filemtime($folder);

            // A name with no process is of before the names held it: an hour is more than a suite's time.
            if ($age > self::DAY || (isset($named[1]) ? !self::lives((int) $named[1]) : $age > 3600)) {
                self::end($folder);
            }
        }
    }

    /** Whether a process lives. */
    private static function lives(int $pid): bool
    {
        // 1: it is there, and another user's.
        return \function_exists('posix_kill') ? posix_kill($pid, 0) || posix_get_last_error() === 1 : self::told('ps', '-p', (string) $pid);
    }

    /** A folder of the run's own with the page in it, ended with this process if it is open then. */
    private static function folder(string $html): string
    {
        if (self::$pid !== getmypid()) {
            self::$pid = (int) getmypid();
            self::$open = [];
            ProcessEnd::last(what: 'a page of headless Chrome', work: static function (): void {
                array_map(self::end(...), array_keys(self::$open));
            });
            self::sweep();
        }

        $folder = sys_get_temp_dir() . self::FOLDER . self::$pid . '-' . bin2hex(random_bytes(4));
        mkdir($folder, 0700, true);
        self::$open[$folder] = null;
        file_put_contents($folder . '/page.html', $html);

        return $folder;
    }
}

/**
 * A page of headless Chrome on its DevTools protocol: a WebSocket of its own, read and written by hand, so the suites
 * need nothing beyond PHP.
 */
final class HeadlessChromeTab
{
    /** @var array<string, true> The events seen. */
    private array $events = [];

    /** @var string[] The addresses the page asked for since it was opened by open(). */
    private array $requests = [];

    private int $sent = 0;

    /** @param resource $socket */
    private function __construct(private $socket)
    {
    }

    /**
     * The first page of the Chrome that listens on the port.
     *
     * @return self|null Null when it answers nothing.
     */
    public static function connect(int $port): ?self
    {
        $targets = json_decode(self::list($port), true) ?: [];
        $target = (string) (array_values(array_filter($targets, static fn (array $one): bool => ($one['type'] ?? '') === 'page'))[0]['webSocketDebuggerUrl'] ?? '');
        $socket = $target === '' ? false : @stream_socket_client('tcp://127.0.0.1:' . $port, $errorNumber, $errorText, 10);

        if (!$socket) {
            return null;
        }

        stream_set_timeout($socket, 30);
        fwrite($socket, 'GET ' . parse_url($target, PHP_URL_PATH) . " HTTP/1.1\r\nHost: 127.0.0.1:{$port}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . 'Sec-WebSocket-Key: ' . base64_encode(random_bytes(16)) . "\r\nSec-WebSocket-Version: 13\r\n\r\n");
        $head = '';

        while (!str_ends_with($head, "\r\n\r\n") && ($line = fgets($socket)) !== false) {
            $head .= $line;
        }

        if (!str_starts_with($head, 'HTTP/1.1 101')) {
            fclose($socket);

            return null;
        }

        return new self($socket);
    }

    /**
     * Chrome's list of its pages, as JSON, '' when it answers none. Read to the length it states: Chrome keeps the
     * connection open, and a read to its end waits the whole time limit.
     */
    private static function list(int $port): string
    {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errorNumber, $errorText, 10);

        if (!$socket) {
            return '';
        }

        stream_set_timeout($socket, 10);
        fwrite($socket, "GET /json/list HTTP/1.1\r\nHost: 127.0.0.1:{$port}\r\n\r\n");
        $length = 0;

        while (($line = fgets($socket)) !== false && trim($line) !== '') {
            $length = preg_match('~^Content-Length:\s*(\d+)~i', $line, $stated) === 1 ? (int) $stated[1] : $length;
        }

        $list = $length > 0 ? (string) stream_get_contents($socket, $length) : '';
        fclose($socket);

        return $list;
    }

    /**
     * A command of the protocol, and its answer.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function call(string $method, array $params = []): array
    {
        $this->send(['id' => ++$this->sent, 'method' => $method, 'params' => (object) $params]);

        while (true) {
            $message = $this->receive();

            if (isset($message['method'])) {
                $this->seen($message);
            } elseif (($message['id'] ?? 0) === $this->sent) {
                return $message['result'] ?? [];
            }
        }
    }

    /** Wait for an event of the protocol, seen already or to come. */
    public function await(string $event): void
    {
        while (!isset($this->events[$event])) {
            $message = $this->receive();
            isset($message['method']) && $this->seen($message);
        }
    }

    /**
     * An event of the protocol, kept: its name, and the address of a request.
     *
     * @param array<string, mixed> $message
     */
    private function seen(array $message): void
    {
        $this->events[$message['method']] = true;

        if ($message['method'] === 'Network.requestWillBeSent') {
            $this->requests[] = (string) ($message['params']['request']['url'] ?? '');
        }
    }

    /** Another page opened in the tab, and waited for, its requests recorded from the first. */
    public function open(string $url): void
    {
        $this->call('Network.enable');
        $this->requests = [];
        unset($this->events['Page.loadEventFired']);
        $this->call('Page.navigate', ['url' => $url]);
        $this->await('Page.loadEventFired');
    }

    /**
     * Every address the page asked for since open(), in order, the document itself first: answered, refused or never
     * reached. What a frame of another site asks for inside itself is that frame's and not here.
     *
     * @return string[]
     */
    public function requests(): array
    {
        return $this->requests;
    }

    /**
     * A script run in the page, awaited when it returns a promise.
     *
     * @return mixed Its value, as JSON brings it.
     */
    public function evaluate(string $expression): mixed
    {
        return $this->call('Runtime.evaluate', ['expression' => $expression, 'returnByValue' => true, 'awaitPromise' => true])['result']['value'] ?? null;
    }

    /** A key pressed and released as the keyboard does: Escape, Tab, Enter, ArrowLeft, ArrowRight or a letter. */
    public function key(string $key): void
    {
        $codes = ['Escape' => 27, 'Tab' => 9, 'Enter' => 13, 'ArrowLeft' => 37, 'ArrowRight' => 39];
        $code = $codes[$key] ?? \ord(strtoupper($key));
        $text = $key === 'Enter' ? "\r" : (\strlen($key) === 1 ? $key : '');
        $this->call('Input.dispatchKeyEvent', ['type' => $text !== '' ? 'keyDown' : 'rawKeyDown', 'key' => $key, 'code' => \strlen($key) === 1 ? 'Key' . strtoupper($key) : $key, 'windowsVirtualKeyCode' => $code, 'text' => $text]);
        $this->call('Input.dispatchKeyEvent', ['type' => 'keyUp', 'key' => $key, 'code' => \strlen($key) === 1 ? 'Key' . strtoupper($key) : $key, 'windowsVirtualKeyCode' => $code]);
    }

    /** Let the page run for a while: its timers, its transitions, its fetches. */
    public function wait(int $milliseconds): void
    {
        $this->evaluate('new Promise((done) => setTimeout(done, ' . $milliseconds . '))');
    }

    public function close(): void
    {
        fclose($this->socket);
    }

    /** One message: a text frame, masked as a client's must be. */
    private function send(array $message): void
    {
        $payload = json_encode($message, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $length = \strlen($payload);
        $mask = random_bytes(4);
        fwrite($this->socket, \chr(0x81) . ($length < 126 ? \chr(0x80 | $length) : ($length < 65536 ? \chr(0xfe) . pack('n', $length) : \chr(0xff) . pack('J', $length)))
            . $mask . ($payload ^ str_repeat($mask, intdiv($length, 4) + 1)));
    }

    /**
     * One message of Chrome's, put together from its frames.
     *
     * @return array<string, mixed>
     */
    private function receive(): array
    {
        $message = '';

        do {
            [$first, $second] = array_values(unpack('C2', $this->exactly(2)) ?: [0, 0]);
            $length = $second & 0x7f;
            $length = $length === 126 ? (unpack('n', $this->exactly(2)) ?: [1 => 0])[1] : ($length === 127 ? (unpack('J', $this->exactly(8)) ?: [1 => 0])[1] : $length);
            $message .= $length > 0 ? $this->exactly($length) : '';
        } while (($first & 0x80) === 0);

        return json_decode($message, true) ?: [];
    }

    /** So many bytes from Chrome, or an error when it closes or keeps silent. */
    private function exactly(int $length): string
    {
        $data = '';
        $silent = microtime(true) + 30;

        while (\strlen($data) < $length) {
            $ready = [$this->socket];
            $none = null;

            // Waited for a little at a time: PHP answers a signal between two waits, not inside one.
            if (!@stream_select($ready, $none, $none, 0, 200000)) {
                if (microtime(true) > $silent) {
                    throw new \RuntimeException('Chrome keeps silent on the DevTools connection');
                }

                continue;
            }

            $chunk = fread($this->socket, $length - \strlen($data));

            if ($chunk === false || ($chunk === '' && feof($this->socket))) {
                throw new \RuntimeException('Chrome closed the DevTools connection');
            }

            $data .= $chunk;
            $silent = microtime(true) + 30;
        }

        return $data;
    }
}
