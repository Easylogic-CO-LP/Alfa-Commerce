<?php

/**
 * TEST ONLY: whole pages of the administrator, as a browser is given them, for a suite that opens them in headless
 * Chrome (harness/HeadlessChrome.php): the template with its header, menu and toolbar, the component's screen in it,
 * and every style and script they name.
 *
 * Each page is made by a process of its own that runs Joomla's administrator application on the suite's run of its own
 * tables (AdminPageWorker.php), signed in as the account given, and is written to a folder of this process's own.
 * A server on a free local port gives the pages and the site's styles, scripts, pictures and fonts to the browser and
 * runs nothing of the site (AdminPageServer.php). The folder and the server go with this process (ProcessEnd).
 *
 *   $pages = AdminPages::serve(userId: OwnShop::superUser($db, 'screens'));
 *   $made = $pages->make(queries: ['items' => 'option=com_alfa&view=items'], language: 'en-GB');
 *   $made['items']['address']       // where the browser opens it
 *   $made['items']['file']          // the same page on the disk, for a suite that reads it with no browser
 *
 * A suite that draws pages itself, the shop's, puts them beside these: its server's address ($pages->site) is the
 * site's while they are drawn, so every file they name is asked of it.
 *
 *   $address = $pages->put(name: 'a product', html: $page);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessEnd.php';

final class AdminPages
{
    /** The line the worker writes after the page, followed by its answer as JSON. */
    public const MARK = "\n@@ALFA-ADMIN-PAGE@@";

    /** Pages made at the same time. */
    private const AT_ONCE = 4;

    private function __construct(private readonly int $userId, private readonly int $rows, private readonly string $folder, public readonly string $site)
    {
    }

    /**
     * The folder and the server of the pages, up until this process ends.
     *
     * @param int $userId The account the pages are made for.
     * @param int $rows The rows a list shows on a page (Joomla's default list limit, 20 on a new site).
     *
     * @throws RuntimeException When the server does not answer.
     */
    public static function serve(int $userId, int $rows = 20): self
    {
        $folder = rtrim(sys_get_temp_dir(), '/') . '/alfa-admin-pages-' . getmypid() . '-' . bin2hex(random_bytes(4));
        mkdir($folder, 0700);
        $free = stream_socket_server('tcp://127.0.0.1:0', $code, $text);
        $port = $free === false ? 0 : (int) substr((string) strrchr((string) stream_socket_get_name($free, false), ':'), 1);
        $free === false || fclose($free);
        $server = $port === 0 ? false : proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $folder, __DIR__ . '/AdminPageServer.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $folder . '/server.log', 'a'], 2 => ['file', $folder . '/server.log', 'a']],
            $pipes,
            $folder,
            array_merge(getenv(), ['ALFA_ADMIN_PAGES' => $folder, 'ALFA_ADMIN_PAGES_ROOT' => JPATH_ROOT]),
        );

        if (\is_resource($server)) {
            ProcessEnd::last(what: 'the server of the administrator\'s pages', work: static function () use ($server): void {
                proc_terminate($server);
                proc_close($server);
            });
        }

        ProcessEnd::folder($folder);

        for ($try = 0; $try < 50; $try++) {
            $answers = $port === 0 ? false : @fsockopen('127.0.0.1', $port, $code, $text, 0.2);

            if ($answers !== false) {
                fclose($answers);

                return new self(userId: $userId, rows: $rows, folder: $folder, site: 'http://127.0.0.1:' . $port);
            }

            usleep(100000);
        }

        throw new RuntimeException('AdminPages: no server answers on 127.0.0.1');
    }

    /** A page the suite drew itself, kept beside the others; returns where the browser opens it. */
    public function put(string $name, string $html): string
    {
        $file = 'own-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) . '.html';
        file_put_contents($this->folder . '/' . $file, $html);

        return $this->site . '/' . $file;
    }

    /**
     * Pages made in one language.
     *
     * @param array<string, string> $queries The pages, by a name of the suite's own, each with what follows
     *                                       administrator/index.php? in its address.
     * @param string $language The administrator's language (el-GR).
     *
     * @return array<string, array{address: string, file: string, status: int, problem: string}> By the same names:
     *                                       where the page is opened, its file, its status, and why it is no page, ''
     *                                       when it is one.
     *
     * @throws RuntimeException When a page was not made on the suite's run of its own tables (IsolatedRun::adopted()).
     */
    public function make(array $queries, string $language): array
    {
        $made = [];
        $running = [];
        $waiting = array_keys($queries);

        while ($waiting !== [] || $running !== []) {
            while ($waiting !== [] && \count($running) < self::AT_ONCE) {
                $name = array_shift($waiting);
                $file = $this->folder . '/' . $language . '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) . '.html';
                $running[$name] = [$file, proc_open(
                    [PHP_BINARY, '-d', 'display_errors=0', '-d', 'memory_limit=512M', __DIR__ . '/AdminPageWorker.php'],
                    [0 => ['file', '/dev/null', 'r'], 1 => ['file', $file, 'w'], 2 => ['file', $this->folder . '/said.log', 'a']],
                    $pipes,
                    JPATH_ROOT,
                    array_merge(getenv(), ['ALFA_ADMIN_PAGE_QUERY' => $queries[$name], 'ALFA_ADMIN_PAGE_USER' => (string) $this->userId,
                        'ALFA_ADMIN_PAGE_ROWS' => (string) $this->rows, 'ALFA_ADMIN_PAGE_LANGUAGE' => $language, 'ALFA_ADMIN_PAGE_SITE' => $this->site]),
                )];
            }

            foreach ($running as $name => [$file, $process]) {
                if (\is_resource($process) && proc_get_status($process)['running']) {
                    continue;
                }

                \is_resource($process) && proc_close($process);
                unset($running[$name]);
                $made[$name] = $this->answered(name: $name, file: $file);
            }

            usleep(10000);
        }

        return array_merge(array_intersect_key($queries, $made), $made);
    }

    /**
     * What a page's process left: the page alone kept in its file, its answer read.
     *
     * @return array{address: string, file: string, status: int, problem: string}
     */
    private function answered(string $name, string $file): array
    {
        $said = (string) file_get_contents($file);
        $at = strrpos($said, self::MARK);
        $answer = $at === false ? [] : (json_decode(trim(substr($said, $at + \strlen(self::MARK))), true) ?: []);
        file_put_contents($file, $at === false ? $said : substr($said, 0, $at));

        if (class_exists('IsolatedRun', false) && $answer !== []) {
            IsolatedRun::adopted(stated: $answer['isolated'] ?? null, process: 'the page ' . $name);
        }

        $status = (int) ($answer['status'] ?? 0);

        return [
            'address' => $this->site . '/administrator/' . basename($file),
            'file' => $file,
            'status' => $status,
            'problem' => match (true) {
                $answer === [] => 'its process ended without its answer',
                ($answer['ended'] ?? '') !== '' => (string) $answer['ended'],
                ($answer['location'] ?? '') !== '' => 'sent on to ' . $answer['location'],
                $status !== 200 => 'answered ' . $status,
                default => '',
            },
        ];
    }
}
