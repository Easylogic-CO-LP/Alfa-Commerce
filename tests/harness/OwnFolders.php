<?php

/**
 * TEST ONLY: the upload folder and the download store of a process of a suite that writes nothing of the shop's: a run
 * of its own tables (harness IsolatedRun) and the seam's copies (harness ProcessSeam) alike, so the media code and the
 * store of purchased files write and delete there, never in the shop's images/commerce or the shop's store.
 *
 * WHY THIS EXISTS. The component's settings name the upload folder (media_save_location) and the download store
 * (downloads_storage_path). A process whose settings are the shop's writes the files it saves into the shop's folders
 * and deletes the files of the rows it deletes from them: a sealed save of a product's image made the shop's
 * images/commerce on the clean site of build 86. The one rule: the process's settings of the component name folders of
 * its own.
 *
 * WHAT IT DOES. make() makes tmp/<prefix>media and tmp/<prefix>downloads under the site's root, removes first the ones
 * an earlier process of the same word left (every one of them, or, given an age, the ones older than it, where several
 * processes of the word may run at once), and keeps their removal for this process's end, however it ends but by
 * SIGKILL (harness ProcessEnd). upload() and store() name them; settings() puts them in the component's settings beside
 * the others. Where they are written in (the run's extensions, the seam's copy of them, Joomla's components in memory)
 * is its caller's.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessEnd.php';

final class OwnFolders
{
    /** The prefix this process's folders are named by, null when it has none. */
    private static ?string $prefix = null;

    /**
     * One of a process's folders, relative to the site's root: its upload folder (media) or its download store
     * (downloads).
     *
     * @param string $prefix The process's prefix: a run's table prefix, a run's word and six hex digits in memory, the
     *                       seam's word and six hex digits.
     * @param string $kind media or downloads.
     */
    public static function of(string $prefix, string $kind = 'media'): string
    {
        return 'tmp/' . $prefix . $kind;
    }

    /**
     * Make this process's upload folder and download store, an earlier process's of the word removed first, and keep
     * their removal for this process's end (the header).
     *
     * @param string $word The word its prefix begins with.
     * @param string $prefix Its prefix: the word, six hex digits and _.
     * @param int|null $olderThan Seconds: only the leftovers older than this are removed (several processes of the word
     *                            may run at once); null for every one.
     *
     * @throws \RuntimeException When a folder cannot be made.
     */
    public static function make(string $word, string $prefix, ?int $olderThan = null): void
    {
        foreach (['media', 'downloads'] as $kind) {
            foreach (glob(JPATH_ROOT . '/tmp/' . $word . '[0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f]_' . $kind, GLOB_ONLYDIR) ?: [] as $left) {
                if ($olderThan === null || (int) filemtime($left) < time() - $olderThan) {
                    self::removeTree($left);
                }
            }
        }

        self::$prefix = $prefix;

        foreach ([JPATH_ROOT . '/' . self::upload(), (string) self::store()] as $folder) {
            if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
                throw new \RuntimeException('the folder ' . $folder . ' cannot be made');
            }

            ProcessEnd::last(what: 'the folder ' . $folder, work: static fn () => self::removeTree($folder));
        }
    }

    /** This process's upload folder, relative to the site's root (media_save_location); null when it has none. */
    public static function upload(): ?string
    {
        return self::$prefix === null ? null : self::of(prefix: self::$prefix);
    }

    /** This process's download store, its whole path (downloads_storage_path); null when it has none. */
    public static function store(): ?string
    {
        return self::$prefix === null ? null : rtrim(JPATH_ROOT, '/') . '/' . self::of(prefix: self::$prefix, kind: 'downloads');
    }

    /**
     * The component's settings with this process's two folders in them, beside the others.
     *
     * @param array<string, mixed> $settings The component's settings.
     *
     * @return array<string, mixed>
     *
     * @throws \LogicException When this process has no folders of its own (make() first).
     */
    public static function settings(array $settings): array
    {
        if (self::$prefix === null) {
            throw new \LogicException('OwnFolders::settings(): this process has no folders of its own; make() first');
        }

        $settings['media_save_location'] = self::upload();
        $settings['downloads_storage_path'] = self::store();

        return $settings;
    }

    /**
     * A folder removed with everything in it; nothing when it is not there.
     *
     * @param string $folder The folder's path.
     */
    public static function removeTree(string $folder): void
    {
        if (!is_dir($folder)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($folder);
    }
}
